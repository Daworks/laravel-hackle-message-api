<?php

namespace Daworks\HackleMessage\Exceptions;

/** 연결 오류나 타임아웃으로 응답을 받지 못한 경우. 접수 여부를 알 수 없다. */
class NoResponseException extends HackleException
{
    public function mayHaveBeenAccepted(): bool
    {
        return true;
    }
}
