<?php

namespace Daworks\HackleMessage\Exceptions;

use Exception;

/**
 * 이 패키지가 던지는 모든 예외의 부모.
 *
 * Guzzle 예외는 요청 객체(API 키 헤더, 수신번호 본문)를 들고 있으므로
 * previous 로 연결하지 않는다.
 */
class HackleException extends Exception
{
    private bool $possiblyAccepted = false;

    /** 핵클 오류 코드(예: A304). 핵클이 응답한 오류가 아니면 null. */
    public function getErrorCode(): ?string
    {
        return null;
    }

    /** HTTP 상태 코드. 응답을 받지 못했으면 null. */
    public function getStatusCode(): ?int
    {
        return null;
    }

    /**
     * 핵클이 요청을 이미 접수했을 가능성이 있는지 여부.
     *
     * 참이면 다시 보냈을 때 중복 발송될 수 있다. 자동 재시도 중 한 번이라도 응답을
     * 받지 못했다면 마지막 시도가 거절되었어도 참이다.
     */
    public function mayHaveBeenAccepted(): bool
    {
        return $this->possiblyAccepted;
    }

    /** @internal */
    public function markAsPossiblyAccepted(): static
    {
        $this->possiblyAccepted = true;

        return $this;
    }
}
