<?php

namespace Daworks\HackleMessage\Exceptions;

/** 성공 상태 코드를 받았지만 본문이 문서의 형식과 다른 경우. */
class UnexpectedResponseException extends HackleException
{
    public function __construct(private readonly int $statusCode)
    {
        parent::__construct(
            sprintf('핵클 API의 응답을 해석할 수 없습니다. (HTTP %d)', $statusCode),
            $statusCode
        );
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function mayHaveBeenAccepted(): bool
    {
        return true;
    }
}
