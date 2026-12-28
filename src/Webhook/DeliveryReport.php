<?php

namespace Daworks\HackleMessage\Webhook;

use Carbon\CarbonImmutable;
use Daworks\HackleMessage\Exceptions\InvalidWebhookException;
use Daworks\HackleMessage\Responses\Response;
use SensitiveParameter;

/** 핵클이 웹훅으로 보낸 메시지 하나의 최종 발송 결과. */
class DeliveryReport extends Response
{
    use ReadsReportValues;

    /** SendResponse 의 messageKey 와 같은 값. */
    public readonly string $messageKey;

    public readonly ?string $groupKey;

    /** 전체 발송 성공 여부. 대체 발송이 성공해도 true 이다. 핵클이 보내지 않았으면 null. */
    public readonly ?bool $success;

    /** 메시지 처리 시각(KST). */
    public readonly ?CarbonImmutable $processedAt;

    /** 주 채널의 결과. */
    public readonly ?ChannelResult $primary;

    /** 대체 채널의 결과. 대체 발송을 하지 않았으면 null. */
    public readonly ?ChannelResult $fallback;

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidWebhookException messageKey 가 없는 경우 */
    public function __construct(#[SensitiveParameter] array $payload)
    {
        parent::__construct($payload);

        $messageKey = $this->text('messageKey') ?? '';

        if (trim($messageKey) === '') {
            throw new InvalidWebhookException('핵클 웹훅에 messageKey가 없습니다.');
        }

        $this->messageKey = $messageKey;
        $this->groupKey = $this->text('groupKey');
        $this->success = $this->flag('success');
        $this->processedAt = $this->time('processedAt');
        $this->primary = $this->channel('primary');
        $this->fallback = $this->channel('fallback');
    }

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidWebhookException */
    public static function fromJson(#[SensitiveParameter] string $json): self
    {
        $payload = json_decode($json, true);

        return is_array($payload)
            ? new self($payload)
            : throw new InvalidWebhookException('핵클 웹훅의 본문을 해석할 수 없습니다.');
    }

    private function channel(string $key): ?ChannelResult
    {
        $value = $this->get($key);

        return is_array($value) ? new ChannelResult($value) : null;
    }
}
