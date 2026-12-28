<?php

namespace Daworks\HackleMessage\Sms;

use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Daworks\HackleMessage\HackleClient;
use Daworks\HackleMessage\Responses\Sender;
use Daworks\HackleMessage\Responses\SendResponse;
use SensitiveParameter;

/**
 * 문자 API.
 *
 * @see https://message-docs.hackle.io/api/text-message
 */
class Sms
{
    public function __construct(private readonly HackleClient $client)
    {
    }

    /**
     * 문자를 발송한다. 예약 시각이 있으면 예약 발송으로 접수한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function send(#[SensitiveParameter] SmsMessage $message): SendResponse
    {
        $message->validate();
        $message->uploadFiles($this->uploadFile(...));

        return $this->client->send(
            $message->isReserved() ? '/v1/reservations/text' : '/v1/messages/text/send',
            $message->toArray(),
            $message->getIdempotencyKey()
        );
    }

    /**
     * MMS 첨부 파일을 업로드하고 파일 키를 돌려준다.
     *
     * @param  string  $contents  파일 내용. base64 로 변환하지 않은 원본이다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function uploadFile(string $fileName, #[SensitiveParameter] string $contents): string
    {
        $fileKey = $this->client->upload('/v1/messages/text/files', 'file', $fileName, $contents)['fileKey'] ?? null;

        return is_string($fileKey) && $fileKey !== '' ? $fileKey : throw new UnexpectedResponseException(201);
    }

    /**
     * 워크스페이스에 등록된 발신번호를 조회한다.
     *
     * @return \Daworks\HackleMessage\Responses\Sender[]
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function senders(): array
    {
        return Sender::collect($this->client->get('/v1/messages/text/senders'));
    }
}
