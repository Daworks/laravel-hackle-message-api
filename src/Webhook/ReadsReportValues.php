<?php

namespace Daworks\HackleMessage\Webhook;

use Carbon\CarbonImmutable;
use Exception;

/**
 * 웹훅에서 값을 읽는다.
 *
 * 핵클은 값이 없는 필드를 보내지 않는다. 항목 하나의 형식이 달라졌다고 결과 전체를
 * 잃지 않도록, 읽을 수 없는 값은 null 로 둔다. 원본은 get() 으로 읽을 수 있다.
 *
 * @internal
 */
trait ReadsReportValues
{
    private function text(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    private function flag(string $key): ?bool
    {
        $value = $this->get($key);

        return is_bool($value) ? $value : null;
    }

    /** 핵클은 시간대 표기 없이 한국 시간을 보낸다. */
    private function time(string $key): ?CarbonImmutable
    {
        $value = $this->get($key);

        // '내일' 처럼 날짜 형식이 아닌 문자열도 해석되지 않게 앞부분을 확인한다.
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value)) {
            return null;
        }

        try {
            return (new CarbonImmutable($value, 'Asia/Seoul'))->setTimezone('Asia/Seoul');
        } catch (Exception) {
            return null;
        }
    }
}
