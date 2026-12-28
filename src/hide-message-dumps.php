<?php

use Daworks\HackleMessage\Message;
use Symfony\Component\VarDumper\Caster\Caster;
use Symfony\Component\VarDumper\Cloner\AbstractCloner;

// dump() 와 dd() 는 __debugInfo() 가 있어도 원래 프로퍼티를 함께 보여 준다. 라라벨은 서비스
// 프로바이더를 등록하기 전에 덤프 도구를 만들므로, Composer 가 이 파일을 먼저 읽게 한다.
if (class_exists(AbstractCloner::class)) {
    AbstractCloner::$defaultCasters[Message::class] = static function (Message $message): array {
        $properties = [];

        foreach ($message->__debugInfo() as $name => $value) {
            $properties[Caster::PREFIX_PROTECTED . $name] = $value;
        }

        return $properties;
    };
}
