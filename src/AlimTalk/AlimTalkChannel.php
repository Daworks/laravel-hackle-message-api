<?php

namespace Daworks\HackleMessage\AlimTalk;

use Daworks\HackleMessage\IdempotencyKey;
use Daworks\HackleMessage\Responses\SendResponse;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class AlimTalkChannel
{
    public function __construct(private readonly AlimTalk $alimTalk)
    {
    }

    /**
     * 알림의 toAlimTalk() 이 만든 알림톡을 발송한다.
     *
     * 반환값은 라라벨이 NotificationSent 이벤트의 $response 로 전달한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function send(
        #[SensitiveParameter] mixed $notifiable,
        #[SensitiveParameter] Notification $notification
    ): SendResponse {
        /** @var \Daworks\HackleMessage\AlimTalk\AlimTalkMessage $message */
        $message = $notification->{'toAlimTalk'}($notifiable);

        if (
            $message->getIdempotencyKey() === null
            && $key = IdempotencyKey::forNotification($notification, 'alimtalk', $message)
        ) {
            $message->idempotencyKey($key);
        }

        return $this->alimTalk->send($message);
    }
}
