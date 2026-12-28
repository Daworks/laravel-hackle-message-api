<?php

namespace Daworks\HackleMessage;

use Daworks\HackleMessage\AlimTalk\AlimTalk;
use Daworks\HackleMessage\Sms\Sms;

/** Hackle 파사드의 진입점. */
class HackleManager
{
    public function __construct(private readonly Sms $sms, private readonly AlimTalk $alimTalk)
    {
    }

    public function sms(): Sms
    {
        return $this->sms;
    }

    public function alimTalk(): AlimTalk
    {
        return $this->alimTalk;
    }
}
