<?php

namespace Daworks\HackleMessage\Webhook;

use Carbon\CarbonImmutable;
use Daworks\HackleMessage\Responses\Response;

/** 주 채널 또는 대체 채널 하나의 발송 결과. */
class ChannelResult extends Response
{
    use ReadsReportValues;

    /** KAKAO_MESSAGE, TEXT_MESSAGE, RCS_MESSAGE 등. 새로운 값이 올 수 있다. */
    public readonly ?string $channelType;

    /** ALIM_TALK, SMS, LMS, MMS 등. 새로운 값이 올 수 있다. */
    public readonly ?string $messageType;

    public readonly ?bool $success;

    /** 다섯 자리 결과 코드. 성공은 10000 이다. */
    public readonly ?string $resultCode;

    public readonly ?string $resultMessage;

    /** 통신사. */
    public readonly ?string $carrier;

    /** 발송 시각(KST). */
    public readonly ?CarbonImmutable $deliveryAt;

    /** 수신 확인 시각(KST). 발송되었어도 수신 확인을 받지 못했으면 null. */
    public readonly ?CarbonImmutable $receivedAt;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->channelType = $this->text('channelType');
        $this->messageType = $this->text('messageType');
        $this->success = $this->flag('success');
        $this->resultCode = $this->text('resultCode');
        $this->resultMessage = $this->text('resultMessage');
        $this->carrier = $this->text('carrier');
        $this->deliveryAt = $this->time('deliveryAt');
        $this->receivedAt = $this->time('receivedAt');
    }
}
