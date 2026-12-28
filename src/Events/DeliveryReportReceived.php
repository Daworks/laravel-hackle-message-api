<?php

namespace Daworks\HackleMessage\Events;

use Daworks\HackleMessage\Webhook\DeliveryReport;

/**
 * 핵클이 웹훅으로 발송 결과를 보낸 경우.
 *
 * 같은 결과로 여러 번 발생할 수 있다.
 */
class DeliveryReportReceived
{
    public function __construct(public readonly DeliveryReport $report)
    {
    }
}
