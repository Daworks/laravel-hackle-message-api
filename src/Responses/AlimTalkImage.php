<?php

namespace Daworks\HackleMessage\Responses;

/** 업로드한 알림톡 이미지. */
class AlimTalkImage extends Response
{
    protected const STATUS = 201;

    public readonly ?string $url;

    public readonly ?string $name;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->url = $this->scalar('templateImageUrl');
        $this->name = $this->scalar('templateImageName');
    }
}
