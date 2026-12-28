<?php

namespace Daworks\HackleMessage\AlimTalk;

use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Daworks\HackleMessage\HackleClient;
use Daworks\HackleMessage\Responses\AlimTalkImage;
use Daworks\HackleMessage\Responses\Response;
use Daworks\HackleMessage\Responses\SenderProfile;
use Daworks\HackleMessage\Responses\SendResponse;
use Daworks\HackleMessage\Responses\Template;
use Daworks\HackleMessage\Responses\TemplateList;
use Daworks\HackleMessage\Sms\Sms;
use SensitiveParameter;

/**
 * 카카오 알림톡 API.
 *
 * @see https://message-docs.hackle.io/api/alimtalk
 */
class AlimTalk
{
    private const TEMPLATES = '/v1/messages/kakao/alimtalk/templates';

    public function __construct(
        private readonly HackleClient $client,
        private readonly Sms $sms,
        private readonly ?string $defaultProfileKey = null
    ) {
    }

    /**
     * 알림톡을 발송한다. 예약 시각이 있으면 예약 발송으로 접수한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function send(#[SensitiveParameter] AlimTalkMessage $message): SendResponse
    {
        $message->validate();
        $message->getFallback()?->uploadFiles($this->sms->uploadFile(...));

        $path = match ([$message->isReserved(), $message->isTemplateSend()]) {
            [false, false] => '/v1/messages/kakao/alimtalk/send',
            [false, true] => '/v1/messages/kakao/alimtalk/template-send',
            [true, false] => '/v1/reservations/kakao/alimtalk',
            [true, true] => '/v1/reservations/kakao/alimtalk/template',
        };

        return $this->client->send($path, $message->toArray(), $message->getIdempotencyKey());
    }

    /**
     * 알림톡 이미지를 업로드한다.
     *
     * @param  string  $contents  파일 내용. base64 로 변환하지 않은 원본이다.
     * @param  string  $imageType  alim_talk_basic(기본) 또는 alim_talk_item_highlight(아이템 하이라이트)
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function uploadImage(
        string $fileName,
        #[SensitiveParameter] string $contents,
        string $imageType = 'alim_talk_basic'
    ): AlimTalkImage {
        $image = new AlimTalkImage($this->client->upload(
            '/v1/messages/kakao/alimtalk/images?imageType=' . rawurlencode($imageType),
            'imageFile',
            $fileName,
            $contents
        ));

        return ! in_array($image->url, [null, ''], true) ? $image : throw new UnexpectedResponseException(201);
    }

    /**
     * 카카오 발신 프로필 목록을 조회한다.
     *
     * @return \Daworks\HackleMessage\Responses\SenderProfile[]
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function senderProfiles(): array
    {
        return SenderProfile::collect($this->client->get('/v1/messages/kakao/sender-profiles'));
    }

    /**
     * 템플릿 목록을 조회한다.
     *
     * @param  array{profileKey?: string, searchText?: string, reviewStatus?: string|string[], page?: int, size?: int}  $filters
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function templates(array $filters = []): TemplateList
    {
        return new TemplateList($this->client->get(self::TEMPLATES, $filters));
    }

    /**
     * 템플릿 하나의 전체 내용을 조회한다.
     *
     * @param  string|null  $profileKey  생략하면 설정값을 사용한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function template(string $templateCode, ?string $profileKey = null): Template
    {
        $payload = $this->getTemplate($templateCode, '', $profileKey);

        $template = $payload['template'] ?? null;
        $detail = $payload['detail'] ?? [];

        if (! is_array($template) || $template === [] || ! is_array($detail)) {
            throw new UnexpectedResponseException(200);
        }

        return new Template($template, $detail);
    }

    /**
     * 템플릿의 검수 요청 이력을 조회한다. 반려 사유는 comments 에 담긴다.
     *
     * @param  string|null  $profileKey  생략하면 설정값을 사용한다.
     * @return \Daworks\HackleMessage\Responses\Response[]
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function reviewHistories(string $templateCode, ?string $profileKey = null): array
    {
        return Response::collect($this->getTemplate($templateCode, '/review-histories', $profileKey));
    }

    /**
     * 템플릿 카테고리 목록을 조회한다.
     *
     * @return \Daworks\HackleMessage\Responses\Response[]
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function templateCategories(): array
    {
        $payload = $this->client->get('/v1/messages/kakao/alimtalk/template-categories');

        return Response::collect($payload['categories'] ?? null);
    }

    private function getTemplate(string $templateCode, string $suffix, ?string $profileKey): array
    {
        $profileKey = $profileKey ?: $this->defaultProfileKey;

        if (trim($templateCode) === '' || trim((string) $profileKey) === '') {
            throw new InvalidMessageException('템플릿 코드와 발신 프로필 키가 필요합니다.');
        }

        return $this->client->get(
            self::TEMPLATES . '/' . rawurlencode($templateCode) . $suffix,
            ['profileKey' => $profileKey]
        );
    }
}
