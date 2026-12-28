<?php

namespace Daworks\HackleMessage\Responses;

use ArrayAccess;
use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use JsonSerializable;
use LogicException;

/**
 * 핵클 API 응답을 감싸는 읽기 전용 객체.
 *
 * 프로퍼티로 노출하지 않은 필드는 get() 이나 배열 접근으로 읽는다.
 */
class Response implements ArrayAccess, Arrayable, JsonSerializable
{
    /** 이 응답을 돌려주는 API 의 성공 상태 코드. */
    protected const STATUS = 200;

    final protected const READ_ONLY = '핵클 API 응답은 읽기 전용입니다.';

    public function __construct(protected array $payload)
    {
    }

    /**
     * 목록 응답을 객체 배열로 바꾼다.
     *
     * 오류 객체 같은 다른 형식을 빈 목록이나 항목 하나로 다루지 않도록 형식을 확인한다.
     *
     * @return static[]
     *
     * @throws \Daworks\HackleMessage\Exceptions\UnexpectedResponseException
     */
    public static function collect(mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            throw new UnexpectedResponseException(static::STATUS);
        }

        return array_map(
            static fn (mixed $item) => is_array($item)
                ? new static($item)
                : throw new UnexpectedResponseException(static::STATUS),
            $items
        );
    }

    /** 원본 응답에서 값을 꺼낸다. "dot" 표기를 지원한다. */
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->payload, $key, $default);
    }

    /** 문서에 문자열, 숫자, 참·거짓으로 적힌 값을 꺼낸다. 없거나 null 이면 null. */
    protected function scalar(string $key): string|int|float|bool|null
    {
        $value = $this->get($key);

        return $value === null || is_scalar($value)
            ? $value
            : throw new UnexpectedResponseException(static::STATUS);
    }

    /** 문서에 배열이나 객체로 적힌 값을 꺼낸다. 없거나 null 이면 빈 배열. */
    protected function array(string $key): array
    {
        $value = $this->get($key) ?? [];

        return is_array($value) ? $value : throw new UnexpectedResponseException(static::STATUS);
    }

    public function toArray(): array
    {
        return $this->payload;
    }

    public function jsonSerialize(): array
    {
        return $this->payload;
    }

    public function offsetExists(mixed $offset): bool
    {
        return Arr::has($this->payload, $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException(self::READ_ONLY);
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException(self::READ_ONLY);
    }
}
