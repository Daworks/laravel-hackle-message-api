<?php

namespace Daworks\HackleMessage\Exceptions;

/** 10분 안에 같은 멱등키로 이미 요청한 경우 (A301). */
class DuplicateRequestException extends ApiException
{
    public function mayHaveBeenAccepted(): bool
    {
        return true;
    }
}
