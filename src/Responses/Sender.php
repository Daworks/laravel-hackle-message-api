<?php

namespace Daworks\HackleMessage\Responses;

/** 문자 발신번호. */
class Sender extends Response
{
    public readonly ?string $senderNumber;

    public readonly ?string $status;

    public readonly ?string $createdAt;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->senderNumber = $this->get('senderNumber');
        $this->status = $this->get('status');
        $this->createdAt = $this->get('createdAt');
    }
}
