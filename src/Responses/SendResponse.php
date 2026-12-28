<?php

namespace Daworks\HackleMessage\Responses;

/**
 * 발송 또는 예약 요청이 접수되었다는 응답.
 *
 * 수신자에게 전달되었다는 뜻은 아니다. 최종 결과는 핵클 웹훅 리포트로 온다.
 */
class SendResponse extends Response
{
    /** 웹훅 리포트의 messageKey 와 같은 값. 이전 시도가 이미 접수된 경우에는 null. */
    public readonly ?string $messageKey;

    public function __construct(
        array $payload,
        private readonly bool $reserved = false,
        private readonly bool $alreadyAccepted = false
    ) {
        parent::__construct($payload);

        $this->messageKey = $this->get('messageKey');
    }

    /** 예약 발송으로 접수되었는지 여부. */
    public function isReserved(): bool
    {
        return $this->reserved;
    }

    /**
     * 응답을 받지 못한 이전 시도가 이미 접수된 것으로 확인되었는지 여부.
     *
     * 이 경우 핵클은 messageKey 를 다시 알려주지 않는다.
     */
    public function wasAlreadyAccepted(): bool
    {
        return $this->alreadyAccepted;
    }
}
