<?php

namespace Daworks\HackleMessage\Responses;

/** 알림톡 템플릿. */
class Template extends Response
{
    public readonly ?string $templateCode;

    public readonly ?string $templateName;

    public readonly ?string $profileKey;

    public readonly ?string $status;

    /** NONE, REVIEWING, APPROVED, REJECTED 중 하나. */
    public readonly ?string $reviewStatus;

    public readonly ?string $categoryCode;

    /** 본문, 버튼, 검수 코멘트 등 전체 내용. 단건 조회에서만 채워진다. */
    public readonly Response $detail;

    public function __construct(array $payload, array $detail = [])
    {
        parent::__construct($payload);

        $this->templateCode = $this->scalar('templateCode');
        $this->templateName = $this->scalar('templateName');
        $this->profileKey = $this->scalar('profileKey');
        $this->status = $this->scalar('status');
        $this->reviewStatus = $this->scalar('reviewStatus');
        $this->categoryCode = $this->scalar('categoryCode');
        $this->detail = new Response($detail);
    }

    /** 검수가 승인되어 발송에 쓸 수 있는지 여부. */
    public function isApproved(): bool
    {
        return $this->reviewStatus === 'APPROVED';
    }
}
