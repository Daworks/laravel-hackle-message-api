<?php

namespace Daworks\HackleMessage\Responses;

/** 카카오 발신 프로필. */
class SenderProfile extends Response
{
    /** 아직 발급되지 않았으면 null 이며, 이 프로필로는 발송할 수 없다. */
    public readonly ?string $profileKey;

    public readonly ?string $channelId;

    public readonly ?string $status;

    /** @var string[] */
    public readonly array $categoryCodes;

    public readonly ?string $createdAt;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->profileKey = $this->scalar('profileKey');
        $this->channelId = $this->scalar('channelId');
        $this->status = $this->scalar('status');
        $this->categoryCodes = $this->array('categoryCodes');
        $this->createdAt = $this->scalar('createdAt');
    }
}
