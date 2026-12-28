<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\Events\DeliveryReportReceived;
use Daworks\HackleMessage\Exceptions\InvalidWebhookException;
use Daworks\HackleMessage\Webhook\DeliveryReport;
use Daworks\HackleMessage\Webhook\WebhookController;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class WebhookTest extends TestCase
{
    private const SECRET = 'Bearer fake-webhook-secret';

    private const HACKLE_IP = '13.125.84.13';

    /** @var DeliveryReport[] */
    private array $reports = [];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hackle-message.webhook.enabled', true);
        $app['config']->set('hackle-message.webhook.path', 'custom/hackle');
        $app['config']->set('hackle-message.webhook.secret', self::SECRET);
        $app['config']->set('hackle-message.webhook.middleware', [AddTestHeader::class]);
    }

    private function listen(): void
    {
        Event::listen(function (DeliveryReportReceived $event): void {
            $this->reports[] = $event->report;
        });
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'workspaceId' => 12345,
            'messageKey' => 'msg_1',
            'processedAt' => '2026-03-26T14:30:00',
            'success' => true,
            'primary' => [
                'channelType' => 'KAKAO_MESSAGE',
                'messageType' => 'ALIM_TALK',
                'carrier' => 'KT',
                'success' => true,
                'resultCode' => '10000',
                'resultMessage' => '성공',
                'deliveryAt' => '2026-03-26T14:30:05',
                'receivedAt' => '2026-03-26T14:30:10',
            ],
        ];
    }

    private function receive(
        array|string $body,
        ?string $authorization = self::SECRET,
        string $ip = '203.0.113.1',
        array $server = []
    ): TestResponse {
        return $this->call('POST', '/custom/hackle', [], [], [], $server + array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => $authorization,
            'REMOTE_ADDR' => $ip,
        ], 'is_string'), is_array($body) ? json_encode($body) : $body);
    }

    /** 라라벨이 기록하려는 예외를 모은다. */
    private function captureReported(): \ArrayObject
    {
        $reported = new \ArrayObject;
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use ($reported) {
            $reported->append($e);

            return false;
        });

        return $reported;
    }

    public function test_a_report_is_turned_into_an_event(): void
    {
        $this->listen();

        $this->receive($this->payload(['groupKey' => 'group-1']))
            ->assertStatus(200)
            ->assertHeader('X-Test-Middleware', 'yes');

        $this->assertCount(1, $this->reports);
        $report = $this->reports[0];
        $this->assertSame('msg_1', $report->messageKey);
        $this->assertSame('group-1', $report->groupKey);
        $this->assertTrue($report->success);
        $this->assertSame('2026-03-26T14:30:00+09:00', $report->processedAt->toIso8601String());
        $this->assertNull($report->fallback);
        $this->assertSame(12345, $report['workspaceId']);

        $this->assertSame('KAKAO_MESSAGE', $report->primary->channelType);
        $this->assertSame('ALIM_TALK', $report->primary->messageType);
        $this->assertSame('KT', $report->primary->carrier);
        $this->assertTrue($report->primary->success);
        $this->assertSame('10000', $report->primary->resultCode);
        $this->assertSame('성공', $report->primary->resultMessage);
        $this->assertSame('2026-03-26T14:30:05+09:00', $report->primary->deliveryAt->toIso8601String());
        $this->assertSame('2026-03-26T14:30:10+09:00', $report->primary->receivedAt->toIso8601String());
    }

    public function test_a_fallback_result_is_read(): void
    {
        $this->listen();

        $this->receive($this->payload([
            'primary' => ['channelType' => 'KAKAO_MESSAGE', 'success' => false, 'resultCode' => '30208'],
            'fallback' => ['channelType' => 'TEXT_MESSAGE', 'messageType' => 'SMS', 'success' => true],
        ]))->assertStatus(200);

        $this->assertTrue($this->reports[0]->success);
        $this->assertFalse($this->reports[0]->primary->success);
        $this->assertSame('30208', $this->reports[0]->primary->resultCode);
        $this->assertNull($this->reports[0]->primary->receivedAt);
        $this->assertTrue($this->reports[0]->fallback->success);
        $this->assertSame('SMS', $this->reports[0]->fallback->messageType);
    }

    public function test_missing_unknown_and_malformed_fields_do_not_lose_the_report(): void
    {
        $this->listen();

        $this->receive(['messageKey' => 'only-key'])->assertStatus(200);
        $this->receive($this->payload([
            'primary' => ['channelType' => 'RCS_MESSAGE', 'messageType' => 'UNIFIED_LMS', 'newField' => ['a' => 1]],
            'fallback' => ['channelType' => 'NEW_CHANNEL', 'messageType' => 'NEW_TYPE'],
        ]))->assertStatus(200);
        $this->receive($this->payload([
            'groupKey' => ['x'],
            'success' => 'false',
            'processedAt' => 'tomorrow',
            'primary' => ['resultCode' => 10000, 'deliveryAt' => '2026-99-99T00:00:00', 'success' => 1],
            'fallback' => 'none',
        ]))->assertStatus(200);
        $this->receive($this->payload(['processedAt' => '2026-03-26T05:30:00.123Z']))->assertStatus(200);

        [$minimal, $unknown, $malformed, $utc] = $this->reports;

        foreach (['groupKey', 'success', 'processedAt', 'primary', 'fallback'] as $property) {
            $this->assertNull($minimal->{$property}, $property);
        }

        $this->assertSame('RCS_MESSAGE', $unknown->primary->channelType);
        $this->assertSame('UNIFIED_LMS', $unknown->primary->messageType);
        $this->assertSame(1, $unknown->get('primary.newField.a'));
        $this->assertSame('NEW_TYPE', $unknown->fallback->messageType);

        // 읽을 수 없는 값은 성공으로 보이지 않아야 하고, 원본은 남아 있어야 한다.
        $this->assertNull($malformed->groupKey);
        $this->assertNull($malformed->success);
        $this->assertSame('false', $malformed['success']);
        $this->assertNull($malformed->processedAt);
        $this->assertSame('10000', $malformed->primary->resultCode);
        $this->assertNull($malformed->primary->success);
        $this->assertNull($malformed->primary->deliveryAt);
        $this->assertNull($malformed->fallback);

        $this->assertSame('2026-03-26T14:30:00+09:00', $utc->processedAt->toIso8601String());
    }

    public function test_only_real_documented_times_are_read(): void
    {
        $times = [
            '2026-03-26T14:30:00' => '2026-03-26 14:30:00',
            '2026-03-26 14:30:00' => '2026-03-26 14:30:00',
            '2026-03-26T14:30' => '2026-03-26 14:30:00',
            '2026-03-26T14:30:05.123456789' => '2026-03-26 14:30:05',
            '2026-03-26T14:30:00+09:00' => '2026-03-26 14:30:00',
            '2026-03-26T20:30:00Z' => '2026-03-27 05:30:00',
            '2028-02-29T00:00:00' => '2028-02-29 00:00:00',
            '2026-02-29T00:00:00' => null,
            '2026-02-30T14:30:00' => null,
            '2026-13-01T14:30:00' => null,
            '2026-03-26T24:00:00' => null,
            '2026-03-26T14:60:00' => null,
            '2026-03-26T14:30:60' => null,
            '2026-03-26T14:30:00 +1 year' => null,
            '2026-03-26T14:30:00 tomorrow' => null,
            "2026-03-26T14:30:00\n" => null,
            '2026-03-26' => null,
            '' => null,
        ];

        foreach ($times as $sent => $expected) {
            $report = new DeliveryReport($this->payload(['processedAt' => $sent]));

            $this->assertSame($expected, $report->processedAt?->format('Y-m-d H:i:s'), $sent);
            $this->assertSame($sent, $report['processedAt']);
        }
    }

    public function test_a_message_key_of_zero_is_accepted(): void
    {
        $this->listen();

        $this->receive('{"messageKey":"0"}')->assertStatus(200);
        $this->receive('{"messageKey":0}')->assertStatus(200);

        $this->assertSame(['0', '0'], array_map(fn ($report) => $report->messageKey, $this->reports));
    }

    public function test_a_wrong_secret_is_rejected(): void
    {
        $this->listen();
        $reported = $this->captureReported();

        foreach ([null, '', 'fake-webhook-secret', self::SECRET . 'x', strtolower(self::SECRET)] as $authorization) {
            // 인증하지 않은 본문은 해석하지 않으므로 깨져 있어도 401 이다.
            $this->receive('{', $authorization)->assertStatus(401);
        }

        $this->assertSame([], $this->reports);
        $this->assertCount(0, $reported);
    }

    public function test_everything_is_rejected_without_a_secret(): void
    {
        $this->listen();

        // .env 의 true, false, null, empty 는 문자열이 아닌 값이 된다.
        $secrets = [null, '', '  ', "\t\n", true, false, 1, 0, 1.5, [], [self::SECRET], ['a' => 'b'], new \stdClass];

        foreach ($secrets as $secret) {
            config(['hackle-message.webhook.secret' => $secret]);

            foreach ([null, '', '  ', '0', '1', '1.5', 'true', 'Array', self::SECRET] as $authorization) {
                $this->receive($this->payload(), $authorization)->assertStatus(403);
            }
        }

        $this->assertSame([], $this->reports);
    }

    public function test_repeated_authorization_headers_are_rejected(): void
    {
        $this->listen();
        $controller = $this->app->make(WebhookController::class);

        foreach ([
            [[self::SECRET], 200],
            [[self::SECRET, 'other'], 401],
            [['other', self::SECRET], 401],
            [[self::SECRET, self::SECRET], 401],
        ] as [$values, $status]) {
            $request = Request::create('/custom/hackle', 'POST', content: json_encode($this->payload()));
            $request->headers->set('Authorization', $values);

            $this->assertSame($status, $controller($request)->getStatusCode());
        }

        $this->assertCount(1, $this->reports);
    }

    public function test_the_ip_check_is_optional(): void
    {
        $this->receive($this->payload())->assertStatus(200);

        config(['hackle-message.webhook.verify_ip' => true]);
        $this->receive($this->payload())->assertStatus(403);
        $this->receive($this->payload(), self::SECRET, self::HACKLE_IP)->assertStatus(200);
        $this->receive($this->payload(), 'wrong', self::HACKLE_IP)->assertStatus(401);
        // 신뢰하지 않는 프록시가 보낸 헤더로 우회할 수 없다.
        $this->receive($this->payload(), server: ['HTTP_X_FORWARDED_FOR' => self::HACKLE_IP])->assertStatus(403);

        config(['hackle-message.webhook.allowed_ips' => ['203.0.113.0/24']]);
        $this->receive($this->payload())->assertStatus(200);
        $this->receive($this->payload(), self::SECRET, self::HACKLE_IP)->assertStatus(403);

        config(['hackle-message.webhook.allowed_ips' => [['203.0.113.1'], null, ' 203.0.113.1 ']]);
        $this->receive($this->payload())->assertStatus(200);

        foreach ([[], [''], [' '], [['203.0.113.1']], [true], null] as $ips) {
            config(['hackle-message.webhook.allowed_ips' => $ips]);
            $this->receive($this->payload())->assertStatus(403);
        }
    }

    public function test_the_ip_check_uses_the_trusted_proxy_settings(): void
    {
        config(['hackle-message.webhook.verify_ip' => true]);
        $trust = static function (array $proxies): void {
            Request::setTrustedProxies($proxies, Request::HEADER_X_FORWARDED_FOR);

            // 라라벨 11 부터는 전역 미들웨어가 요청마다 이 값으로 다시 설정한다.
            if (method_exists(TrustProxies::class, 'at')) {
                TrustProxies::at($proxies);
            }
        };
        $trust(['203.0.113.1']);

        try {
            $this->receive($this->payload(), server: ['HTTP_X_FORWARDED_FOR' => self::HACKLE_IP])->assertStatus(200);
        } finally {
            $trust([]);
        }
    }

    public function test_an_unreadable_body_is_reported_and_sent_again(): void
    {
        $this->listen();
        $reported = $this->captureReported();
        $bodies = ['', '{"messageKey": "비밀-키', '"text"', 'null', '[]', '{}', '{"messageKey": ""}', '{"messageKey": "  "}', '{"messageKey": ["비밀-키"]}'];

        foreach ($bodies as $body) {
            $this->receive($body)->assertStatus(400);
        }

        $this->assertSame([], $this->reports);
        $this->assertCount(count($bodies), $reported);

        foreach ($reported as $e) {
            $this->assertInstanceOf(InvalidWebhookException::class, $e);
            $this->assertNoWebhookSecrets($e);
        }
    }

    public function test_a_failed_listener_gets_the_report_again(): void
    {
        $reported = $this->captureReported();
        $attempts = 0;

        Event::listen(function (DeliveryReportReceived $event) use (&$attempts): void {
            if (++$attempts === 1) {
                throw new RuntimeException('저장 실패');
            }
        });
        $this->listen();

        $this->receive($this->payload())->assertStatus(500);
        $this->assertSame([], $this->reports);
        $this->assertNoWebhookSecrets($reported[0]);

        $this->receive($this->payload())->assertStatus(200);
        $this->assertCount(1, $this->reports);
    }

    public function test_duplicates_are_delivered_every_time(): void
    {
        $this->listen();

        $this->receive($this->payload())->assertStatus(200);
        $this->receive($this->payload())->assertStatus(200);

        $this->assertSame(['msg_1', 'msg_1'], array_map(fn ($report) => $report->messageKey, $this->reports));
    }

    public function test_the_event_can_be_queued(): void
    {
        Queue::fake();
        Event::listen(DeliveryReportReceived::class, QueuedReportListener::class);

        $this->receive($this->payload())->assertStatus(200);

        $event = unserialize(serialize(new DeliveryReportReceived(new DeliveryReport($this->payload()))));
        $this->assertSame('msg_1', $event->report->messageKey);
        $this->assertSame('2026-03-26T14:30:05+09:00', $event->report->primary->deliveryAt->toIso8601String());
        Queue::assertPushed(CallQueuedListener::class, 1);
    }

    public function test_the_route_works_when_cached_and_closes_when_turned_off(): void
    {
        // route:cache 가 하는 일을 파일 없이 그대로 한다.
        $route = Route::getRoutes()->getByName('hackle-message.webhook');
        $route->prepareForSerialization();
        $routes = new RouteCollection;
        $routes->add($route);
        $this->app['router']->setCompiledRoutes(eval('return ' . var_export($routes->compile(), true) . ';'));

        $this->receive($this->payload())->assertStatus(200)->assertHeader('X-Test-Middleware', 'yes');

        foreach ([false, 'false', null] as $enabled) {
            config(['hackle-message.webhook.enabled' => $enabled]);
            $this->receive($this->payload())->assertStatus(404);
        }
    }

    private function assertNoWebhookSecrets(\Throwable $e): void
    {
        $this->assertNoSecrets($e);

        $text = (string) $e;

        foreach ($e->getTrace() as $frame) {
            $class = $frame['class'] ?? '';

            if (str_starts_with($class, 'Daworks\\HackleMessage\\Webhook\\')) {
                $text .= print_r($frame['args'] ?? [], true);
            }
        }

        $this->assertStringNotContainsString('fake-webhook-secret', $text);
        $this->assertStringNotContainsString('비밀-키', $text);
        $this->assertStringNotContainsString('msg_1', $text);
    }
}

class AddTestHeader
{
    public function handle($request, \Closure $next)
    {
        $response = $next($request);
        $response->headers->set('X-Test-Middleware', 'yes');

        return $response;
    }
}

class QueuedReportListener implements ShouldQueue
{
    public function handle(DeliveryReportReceived $event): void
    {
    }
}
