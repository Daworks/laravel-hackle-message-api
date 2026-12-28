<?php

namespace Daworks\HackleMessage\Sms;

use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Daworks\HackleMessage\Message;
use SensitiveParameter;
use SplFileInfo;

class SmsMessage extends Message
{
    protected string $type = 'SMS';

    protected string $contentType = 'COMM';

    protected ?string $from;

    protected ?string $subject = null;

    protected bool $deferAtNight = false;

    /** @var string[] 업로드를 마친 첨부 파일 키 */
    protected array $fileKeys = [];

    /** @var array<int, array{name: string, contents: string}> 아직 업로드하지 않은 첨부 파일 */
    protected array $files = [];

    public function __construct()
    {
        $this->from = self::normalizeNumber(self::config('sms_from'));
    }

    /** 문자 종류를 지정한다. (SMS / LMS / MMS) */
    public function type(string $type): static
    {
        $this->type = strtoupper($type);

        return $this;
    }

    /** 일반(COMM) 또는 광고(AD) 메시지로 지정한다. */
    public function contentType(string $contentType): static
    {
        $contentType = strtoupper($contentType);

        if (! in_array($contentType, ['COMM', 'AD'], true)) {
            throw new InvalidMessageException('contentType은 COMM 또는 AD여야 합니다.');
        }

        $this->contentType = $contentType;

        return $this;
    }

    /** 발신번호를 지정한다. 하이픈은 제거한다. */
    public function from(#[SensitiveParameter] string $from): static
    {
        $this->from = self::normalizeNumber($from);

        return $this;
    }

    /** 제목을 지정한다. LMS 는 필수, MMS 는 선택이며 SMS 에서는 보내지 않는다. */
    public function subject(#[SensitiveParameter] string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    /** 광고 메시지가 야간(21:00~08:00)에 걸리면 거절하지 않고 다음 08:00 에 보낸다. */
    public function deferAtNight(bool $defer = true): static
    {
        $this->deferAtNight = $defer;

        return $this;
    }

    /** 이미 업로드한 MMS 첨부 파일을 파일 키로 추가한다. */
    public function fileKey(string $fileKey): static
    {
        $this->fileKeys[] = $fileKey;

        return $this;
    }

    /**
     * MMS 첨부 파일을 추가한다. 업로드는 발송 직전에 한다.
     *
     * @param  \SplFileInfo|string  $file  파일 경로 또는 UploadedFile 같은 파일 객체
     *
     * @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException
     */
    public function file(string $name, SplFileInfo|string $file): static
    {
        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        $contents = is_file($path) ? @file_get_contents($path) : false;

        if ($contents === false) {
            throw new InvalidMessageException('첨부 파일을 읽을 수 없습니다.');
        }

        $this->files[] = ['name' => $name, 'contents' => $contents];

        return $this;
    }

    /**
     * 아직 업로드하지 않은 첨부 파일을 올리고 받은 파일 키로 바꾼다.
     *
     * @internal
     *
     * @param  callable(string, string): string  $uploader
     */
    public function uploadFiles(#[SensitiveParameter] callable $uploader): void
    {
        while ($this->files !== []) {
            $this->fileKeys[] = $uploader($this->files[0]['name'], $this->files[0]['contents']);

            array_shift($this->files);
        }
    }

    /**
     * 발송할 수 있는 메시지인지 확인한다. 첨부 파일을 올리기 전에 호출한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException
     */
    public function validate(): void
    {
        self::assertFilled($this->to, '수신번호가');
        $this->validateIdempotencyKey();
        $this->validateContent();
    }

    /**
     * 알림톡의 대체 문자로 쓸 수 있는 메시지인지 확인한다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException
     */
    public function validateFallback(): void
    {
        if (
            $this->to !== null
            || $this->isReserved()
            || $this->contentType === 'AD'
            || $this->deferAtNight
            || $this->groupKey !== null
            || $this->idempotencyKey !== null
        ) {
            throw new InvalidMessageException(
                '대체 문자에는 type, from, subject, content, file, fileKey만 지정할 수 있습니다.'
            );
        }

        $this->validateContent();
    }

    public function toArray(): array
    {
        $body = [
            'messageType' => $this->type,
            'sender' => $this->from,
            'recipient' => $this->to,
            'body' => $this->content,
        ];

        if ($this->type !== 'SMS' && $this->subject !== null) {
            $body['title'] = $this->subject;
        }

        if ($this->fileKeys !== []) {
            $body['attachFileKeys'] = $this->fileKeys;
        }

        if ($this->contentType === 'AD') {
            $body['isAd'] = true;
        }

        if ($this->deferAtNight) {
            $body['deferAtNight'] = true;
        }

        if ($this->groupKey !== null) {
            $body['groupKey'] = $this->groupKey;
        }

        if ($this->scheduledAt !== null) {
            $body['scheduledAt'] = $this->scheduledAt;
        }

        return $body;
    }

    /** 알림톡 요청의 fallback 항목. 문자 발송 요청과 필드 이름이 다르다. */
    public function toFallbackArray(): array
    {
        $content = ['message' => $this->content];

        if ($this->type !== 'SMS' && $this->subject !== null) {
            $content['title'] = $this->subject;
        }

        if ($this->fileKeys !== []) {
            $content['attachFileKeys'] = $this->fileKeys;
        }

        return ['sender' => $this->from, 'messageType' => $this->type, 'content' => $content];
    }

    private function validateContent(): void
    {
        if (! in_array($this->type, ['SMS', 'LMS', 'MMS'], true)) {
            throw new InvalidMessageException('문자 종류는 SMS, LMS, MMS 중 하나여야 합니다.');
        }

        self::assertFilled($this->from, '발신번호가');
        self::assertFilled($this->content, '문자 본문이');

        if ($this->type === 'LMS') {
            self::assertFilled($this->subject, 'LMS 제목이');
        }

        $attachments = count($this->fileKeys) + count($this->files);

        if ($this->type === 'MMS' ? $attachments < 1 || $attachments > 3 : $attachments > 0) {
            throw new InvalidMessageException('첨부 파일은 MMS에만 1개부터 3개까지 지정할 수 있습니다.');
        }
    }
}
