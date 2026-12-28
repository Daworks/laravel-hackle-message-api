<?php

namespace Daworks\HackleMessage\Exceptions;

/** 요청 한도를 넘은 경우 (HTTP 429, A400). */
class RateLimitException extends ApiException
{
    public function __construct(
        int $statusCode,
        ?string $errorCode = null,
        ?string $detail = null,
        private readonly ?int $retryAfter = null
    ) {
        parent::__construct($statusCode, $errorCode, $detail);
    }

    /** 다시 요청하기 전에 기다릴 시간(초). 응답에 없으면 null. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
