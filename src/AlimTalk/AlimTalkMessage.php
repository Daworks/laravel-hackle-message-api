<?php

namespace Daworks\HackleMessage\AlimTalk;

use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Daworks\HackleMessage\Message;
use Daworks\HackleMessage\Sms\SmsMessage;
use SensitiveParameter;

/**
 * 알림톡 메시지.
 *
 * content() 로 본문을 지정하면 전문 발송, 지정하지 않으면 템플릿 발송으로 보낸다.
 */
class AlimTalkMessage extends Message
{
    protected ?string $profileKey;

    protected ?string $templateCode = null;

    /** @var array<string, string> */
    protected array $parameters = [];

    /** @var array 전문 발송에서만 쓰는 content 항목 */
    protected array $extras = [];

    protected ?SmsMessage $fallback = null;

    /** @param  string|null  $profileKey  카카오 발신 프로필 키. 생략하면 설정값을 사용한다. */
    public function __construct(?string $profileKey = null)
    {
        $this->profileKey = $profileKey ?: self::config('profile_key');
    }

    public function profileKey(string $profileKey): static
    {
        $this->profileKey = $profileKey;

        return $this;
    }

    public function templateCode(string $code): static
    {
        $this->templateCode = $code;

        return $this;
    }

    /**
     * 템플릿 변수를 지정한다. 변수 이름은 '#{이름}' 과 '이름' 을 모두 쓸 수 있다.
     *
     * @param  array<string, string|int|float>  $parameters
     */
    public function parameters(#[SensitiveParameter] array $parameters): static
    {
        foreach ($parameters as $name => $value) {
            $name = (string) $name;
            $name = str_starts_with($name, '#{') ? $name : '#{' . $name . '}';

            $this->parameters[$name] = (string) $value;
        }

        return $this;
    }

    /** 강조 표기 제목을 지정한다. (전문 발송) */
    public function title(#[SensitiveParameter] string $title): static
    {
        return $this->extra('templateTitle', $title);
    }

    /** 헤더를 지정한다. (전문 발송) */
    public function header(#[SensitiveParameter] string $header): static
    {
        return $this->extra('templateHeader', $header);
    }

    /** 아이템 목록을 지정한다. ['list' => [...], 'summary' => [...]] (전문 발송) */
    public function item(#[SensitiveParameter] array $item): static
    {
        return $this->extra('templateItem', $item);
    }

    /** 아이템 하이라이트를 지정한다. ['title', 'description', 'imageUrl'] (전문 발송) */
    public function highlight(#[SensitiveParameter] array $highlight): static
    {
        return $this->extra('templateHighlight', $highlight);
    }

    /** 대표 링크를 지정한다. ['linkMo', 'linkPc', 'schemeIos', 'schemeAndroid'] (전문 발송) */
    public function representLink(#[SensitiveParameter] array $link): static
    {
        return $this->extra('templateRepresentLink', $link);
    }

    /** 버튼을 추가한다. (전문 발송) */
    public function addButton(#[SensitiveParameter] array $button): static
    {
        $this->extras['buttons'][] = $button;

        return $this;
    }

    /** 바로연결을 추가한다. (전문 발송) */
    public function addQuickReply(#[SensitiveParameter] array $quickReply): static
    {
        $this->extras['quickReplies'][] = $quickReply;

        return $this;
    }

    /** 알림톡 발송이 실패했을 때 보낼 문자를 지정한다. */
    public function fallback(#[SensitiveParameter] SmsMessage $fallback): static
    {
        $this->fallback = $fallback;

        return $this;
    }

    public function getFallback(): ?SmsMessage
    {
        return $this->fallback;
    }

    /** 템플릿 코드와 변수로 보내는 템플릿 발송인지 여부. */
    public function isTemplateSend(): bool
    {
        return $this->content === null;
    }

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidMessageException */
    public function validate(): void
    {
        self::assertFilled($this->profileKey, '발신 프로필 키가');
        self::assertFilled($this->templateCode, '템플릿 코드가');
        self::assertFilled($this->to, '수신번호가');
        $this->validateIdempotencyKey();

        if ($this->isTemplateSend()) {
            if ($this->extras !== []) {
                throw new InvalidMessageException('제목, 헤더, 아이템, 링크, 버튼은 content()로 본문을 지정한 전문 발송에서만 쓸 수 있습니다.');
            }
        } else {
            self::assertFilled($this->content, '알림톡 본문이');

            if ($this->parameters !== []) {
                throw new InvalidMessageException('content()와 parameters()는 함께 쓸 수 없습니다.');
            }
        }

        $this->fallback?->validateFallback();
    }

    public function toArray(): array
    {
        $body = ['profileKey' => $this->profileKey, 'recipient' => $this->to];

        if ($this->isTemplateSend()) {
            $body['templateCode'] = $this->templateCode;

            if ($this->parameters !== []) {
                $body['parameters'] = $this->parameters;
            }
        } else {
            $body['content'] = [
                'templateCode' => $this->templateCode,
                'message' => $this->content,
            ] + $this->extras;
        }

        if ($this->fallback !== null) {
            $body['fallback'] = $this->fallback->toFallbackArray();
        }

        if ($this->groupKey !== null) {
            $body['groupKey'] = $this->groupKey;
        }

        if ($this->scheduledAt !== null) {
            $body['scheduledAt'] = $this->scheduledAt;
        }

        return $body;
    }

    private function extra(string $name, #[SensitiveParameter] mixed $value): static
    {
        $this->extras[$name] = $value;

        return $this;
    }
}
