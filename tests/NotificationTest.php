<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\AlimTalk\AlimTalkChannel;
use Daworks\HackleMessage\AlimTalk\AlimTalkMessage;
use Daworks\HackleMessage\Exceptions\NoResponseException;
use Daworks\HackleMessage\HackleMessageServiceProvider;
use Daworks\HackleMessage\Responses\SendResponse;
use Daworks\HackleMessage\Sms\SmsChannel;
use Daworks\HackleMessage\Sms\SmsMessage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class NotificationTest extends TestCase
{
    private function notifiable(string $phone = self::TO): AnonymousNotifiable
    {
        return NotificationFacade::route('phone', $phone);
    }

    public function test_it_sends_through_both_channels(): void
    {
        Event::fake([NotificationSent::class]);
        $this->fake([$this->accepted('msg_sms'), $this->accepted('msg_talk')]);

        $this->notifiable()->notify(new OrderNotification);

        $this->assertSame('/v1/messages/text/send', $this->sent(0)->getUri()->getPath());
        $this->assertSame('/v1/messages/kakao/alimtalk/template-send', $this->sent(1)->getUri()->getPath());
        $this->assertNotSame($this->sentKey(0), $this->sentKey(1));

        foreach (['msg_sms', 'msg_talk'] as $messageKey) {
            Event::assertDispatched(
                NotificationSent::class,
                fn ($event) => $event->response instanceof SendResponse && $event->response->messageKey === $messageKey
            );
        }
    }

    public function test_each_notifiable_and_each_send_gets_its_own_key(): void
    {
        $this->fake(array_fill(0, 6, $this->accepted()));

        $notification = new OrderNotification;
        NotificationFacade::send([$this->notifiable(), $this->notifiable('01000000002')], $notification);
        $this->notifiable()->notify($notification);

        $keys = array_map(fn ($index) => $this->sentKey($index), range(0, 5));
        $this->assertCount(6, array_unique($keys));

        foreach ($keys as $key) {
            $this->assertStringNotContainsString(self::TO, $key);
        }
    }

    public function test_a_queued_job_keeps_the_same_key_when_it_runs_again(): void
    {
        foreach ([SmsChannel::class, AlimTalkChannel::class] as $channel) {
            $this->assertKeyIsKeptWhenQueuedJobRunsAgain($channel);
        }
    }

    private function assertKeyIsKeptWhenQueuedJobRunsAgain(string $channel): void
    {
        Queue::fake();
        $this->notifiable()->notify(new QueuedOrderNotification($channel));

        $job = null;
        Queue::assertPushed(SendQueuedNotifications::class, function ($pushed) use (&$job) {
            $job = serialize($pushed);

            return true;
        });

        $timeout = new ConnectException('cURL error 28: timed out', new Request('POST', 'https://hackle.invalid'));
        $this->fake([$timeout, $timeout, $this->accepted()]);

        // 워커는 시도할 때마다 직렬화된 작업을 새로 읽는다.
        $this->assertInstanceOf(
            NoResponseException::class,
            $this->catchException(fn () => $this->app->call([unserialize($job), 'handle']))
        );
        $this->app->call([unserialize($job), 'handle']);

        $this->assertCount(3, $this->history);
        $this->assertSame($this->sentKey(0), $this->sentKey(1));
        $this->assertSame($this->sentKey(0), $this->sentKey(2));
    }

    public function test_an_explicit_key_is_kept(): void
    {
        $this->fake([$this->accepted()]);

        $notification = new class extends Notification {
            public function via($notifiable): array
            {
                return [SmsChannel::class];
            }

            public function toSms($notifiable): SmsMessage
            {
                return (new SmsMessage)->to('01000000001')->content('본문')->idempotencyKey('order-1');
            }
        };

        $this->notifiable()->notify($notification);

        $this->assertSame('order-1', $this->sentKey());
    }

    public function test_the_config_can_be_published(): void
    {
        $paths = ServiceProvider::pathsToPublish(HackleMessageServiceProvider::class, 'hackle-message-config');

        $this->assertSame([$this->app->configPath('hackle-message.php')], array_values($paths));
        $this->assertFileExists(array_key_first($paths));
    }
}

class OrderNotification extends Notification
{
    public function via($notifiable): array
    {
        return [SmsChannel::class, AlimTalkChannel::class];
    }

    public function toSms($notifiable): SmsMessage
    {
        return (new SmsMessage)->to($notifiable->routes['phone'])->content('주문이 접수되었습니다.');
    }

    public function toAlimTalk($notifiable): AlimTalkMessage
    {
        return (new AlimTalkMessage)->to($notifiable->routes['phone'])->templateCode('T1')->parameters(['이름' => '홍길동']);
    }
}

class QueuedOrderNotification extends OrderNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $channel)
    {
    }

    public function via($notifiable): array
    {
        return [$this->channel];
    }
}
