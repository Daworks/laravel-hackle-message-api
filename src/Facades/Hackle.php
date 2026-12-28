<?php

namespace Daworks\HackleMessage\Facades;

use Daworks\HackleMessage\HackleManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Daworks\HackleMessage\Sms\Sms sms()
 * @method static \Daworks\HackleMessage\AlimTalk\AlimTalk alimTalk()
 *
 * @see \Daworks\HackleMessage\HackleManager
 */
class Hackle extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return HackleManager::class;
    }
}
