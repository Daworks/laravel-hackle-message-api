<?php

namespace Daworks\HackleMessage\Sms;

use Daworks\HackleMessage\IdempotencyKey;
use Daworks\HackleMessage\Responses\SendResponse;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class SmsChannel
{
    public function __construct(private readonly Sms $sms)
    {
    }

    /**
     * 알림의 toSms() 가 만든 문자를 발송한다.
     *
     * 반환값은 라라벨이 NotificationSent 이벤트의 $response 로 전달한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function send(
        #[SensitiveParameter] mixed $notifiable,
        #[SensitiveParameter] Notification $notification
    ): SendResponse {
        /** @var \Daworks\HackleMessage\Sms\SmsMessage $message */
        $message = $notification->{'toSms'}($notifiable);

        if (
            $message->getIdempotencyKey() === null
            && $key = IdempotencyKey::forNotification($notification, 'sms', $message)
        ) {
            $message->idempotencyKey($key);
        }

        return $this->sms->send($message);
    }
}
