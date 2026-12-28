<?php

namespace Daworks\HackleMessage;

use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** @internal */
final class IdempotencyKey
{
    /** @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException */
    public static function assertValid(string $key): void
    {
        // '$' 는 끝의 줄바꿈을 허용하므로 'D' 를 붙인다.
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $key)) {
            throw new InvalidMessageException('멱등키는 영문, 숫자, 하이픈, 언더스코어로 64자까지 쓸 수 있습니다.');
        }
    }

    /**
     * 알림 아이디로 멱등키를 만든다.
     *
     * 알림 아이디는 큐가 작업을 다시 시도해도 바뀌지 않으므로 재시도에도 같은 키가
     * 나온다. 한 알림을 여러 채널이나 여러 수신자에게 보낼 때 키가 겹치지 않도록
     * 채널과 수신번호를 함께 넣고, 번호가 드러나지 않게 해시한다.
     */
    public static function forNotification(
        #[SensitiveParameter] Notification $notification,
        string $channel,
        #[SensitiveParameter] Message $message
    ): ?string {
        if (empty($notification->id)) {
            return null;
        }

        return hash('sha256', implode('|', [$notification->id, $channel, $message->getRecipient()]));
    }
}
