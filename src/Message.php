<?php

namespace Daworks\HackleMessage;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Exception;
use Illuminate\Container\Container;
use SensitiveParameter;

/** 문자와 알림톡 메시지가 함께 쓰는 값. 메시지 하나에 수신자는 한 명이다. */
abstract class Message
{
    protected ?string $to = null;

    protected ?string $content = null;

    protected ?string $groupKey = null;

    protected ?string $scheduledAt = null;

    protected ?string $idempotencyKey = null;

    /** API 요청 본문. */
    abstract public function toArray(): array;

    /**
     * 수신번호를 지정한다. 하이픈은 제거한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException 다른 번호로 다시 호출한 경우
     */
    public function to(#[SensitiveParameter] string $to): static
    {
        $to = self::normalizeNumber($to);

        // laravel-sens 의 SmsMessage 는 호출할 때마다 수신자를 추가한다. 조용히 덮어쓰면 수신자가 빠진다.
        if ($this->to !== null && $this->to !== $to) {
            throw new InvalidMessageException('메시지 하나에는 수신자를 한 명만 지정할 수 있습니다. 수신자마다 메시지를 만드십시오.');
        }

        $this->to = $to;

        return $this;
    }

    public function content(#[SensitiveParameter] string $content): static
    {
        $this->content = $content;

        return $this;
    }

    /** 여러 발송을 묶어 식별할 그룹 키를 지정한다. 웹훅 리포트에 함께 전달된다. */
    public function groupKey(string $groupKey): static
    {
        $this->groupKey = $groupKey;

        return $this;
    }

    /** 멱등키를 지정한다. 영문, 숫자, 하이픈, 언더스코어로 64자까지 쓸 수 있다. */
    public function idempotencyKey(string $key): static
    {
        $this->idempotencyKey = $key;

        return $this;
    }

    /**
     * 예약 발송 시각을 지정한다. 핵클은 1분 이후부터 30일 이내만 받는다.
     *
     * @param  \DateTimeInterface|string  $reserveTime  문자열은 YYYY-MM-DD HH:mm 또는 YYYY-MM-DD HH:mm:ss
     * @param  string  $reserveTimeZone  문자열로 지정한 시각의 시간대
     *
     * @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException
     */
    public function setReserved(DateTimeInterface|string $reserveTime, string $reserveTimeZone = 'Asia/Seoul'): static
    {
        if (is_string($reserveTime)) {
            $reserveTime = self::parseTime($reserveTime, $reserveTimeZone);
        }

        // 핵클은 시간대 표기 없이 한국 시간만 받는다.
        $this->scheduledAt = DateTimeImmutable::createFromInterface($reserveTime)
            ->setTimezone(new DateTimeZone('Asia/Seoul'))
            ->format('Y-m-d H:i:s');

        return $this;
    }

    public function getRecipient(): ?string
    {
        return $this->to;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function isReserved(): bool
    {
        return $this->scheduledAt !== null;
    }

    /** var_dump() 나 print_r() 에 수신번호와 본문이 드러나지 않게, 아래 값만 그대로 보여 준다. */
    public function __debugInfo(): array
    {
        $visible = ['type', 'contentType', 'deferAtNight', 'scheduledAt', 'templateCode'];
        $info = get_object_vars($this);

        foreach ($info as $name => $value) {
            if (! in_array($name, $visible, true) && ! $value instanceof self && ! empty($value)) {
                $info[$name] = '[가림]';
            }
        }

        return $info;
    }

    /** 라라벨을 부팅하지 않은 단위 테스트에서도 메시지를 만들 수 있게, 설정이 없으면 null 을 돌려준다. */
    protected static function config(string $key): mixed
    {
        $container = Container::getInstance();

        return $container->bound('config') ? $container->make('config')->get("hackle-message.{$key}") : null;
    }

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException */
    protected function validateIdempotencyKey(): void
    {
        if ($this->idempotencyKey !== null) {
            IdempotencyKey::assertValid($this->idempotencyKey);
        }
    }

    protected static function normalizeNumber(#[SensitiveParameter] ?string $number): string
    {
        return str_replace('-', '', trim((string) $number));
    }

    protected static function isBlank(#[SensitiveParameter] ?string $value): bool
    {
        return trim((string) $value) === '';
    }

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException */
    protected static function assertFilled(#[SensitiveParameter] ?string $value, string $label): void
    {
        if (self::isBlank($value)) {
            throw new InvalidMessageException("{$label} 지정되지 않았습니다.");
        }
    }

    private static function parseTime(string $time, string $timeZone): DateTimeImmutable
    {
        try {
            $zone = new DateTimeZone($timeZone);
        } catch (Exception) {
            throw new InvalidMessageException('예약 시각의 시간대가 올바르지 않습니다.');
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!' . $format, $time, $zone);

            // 2월 30일처럼 없는 날짜는 다른 날로 넘어가므로 되돌려 비교한다.
            if ($parsed !== false && $parsed->format($format) === $time) {
                return $parsed;
            }
        }

        throw new InvalidMessageException('예약 시각은 YYYY-MM-DD HH:mm 또는 YYYY-MM-DD HH:mm:ss 형식이어야 합니다.');
    }
}
