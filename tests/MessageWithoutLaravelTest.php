<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\AlimTalk\AlimTalkMessage;
use Daworks\HackleMessage\Sms\SmsMessage;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/** 라라벨을 부팅하지 않는 단위 테스트에서도 메시지를 만들 수 있어야 한다. */
class MessageWithoutLaravelTest extends PHPUnitTestCase
{
    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        Container::setInstance(null);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public function test_messages_can_be_built_without_the_config(): void
    {
        $sms = (new SmsMessage)->from('02-0000-0000')->to('010-0000-0001')->content('본문');
        $alimTalk = (new AlimTalkMessage('fake-profile'))->templateCode('T1')->to('010-0000-0001');

        $this->assertSame('0200000000', $sms->toArray()['sender']);
        $this->assertSame('fake-profile', $alimTalk->toArray()['profileKey']);
        $this->assertNull((new AlimTalkMessage)->toArray()['profileKey']);
    }
}
