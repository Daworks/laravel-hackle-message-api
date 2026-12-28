<?php

namespace Daworks\HackleMessage\Responses;

use ArrayAccess;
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
    final protected const READ_ONLY = '핵클 API 응답은 읽기 전용입니다.';

    public function __construct(protected array $payload)
    {
    }

    /** @return static[] */
    public static function collect(array $items): array
    {
        return array_values(array_map(
            static fn (array $item) => new static($item),
            array_filter($items, 'is_array')
        ));
    }

    /** 원본 응답에서 값을 꺼낸다. "dot" 표기를 지원한다. */
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->payload, $key, $default);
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
