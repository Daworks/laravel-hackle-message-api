<?php

namespace Daworks\HackleMessage\Exceptions;

/** 핵클이 오류를 응답한 경우. */
class ApiException extends HackleException
{
    /**
     * 문서의 "API 요청 단계 에러 코드" 중 이 패키지가 쓰는 API 에 해당하는 항목.
     * 핵클은 message 없이 code 만 응답하기도 한다.
     *
     * @see https://message-docs.hackle.io/api/start/response-code
     */
    private const DESCRIPTIONS = [
        'A100' => '요청에 API 키가 없습니다.',
        'A101' => '유효하지 않은 API 키입니다.',
        'A200' => '차단된 워크스페이스입니다.',
        'A201' => '접속 허용 IP에 등록되지 않은 IP입니다.',
        'A300' => '멱등키 형식이 잘못되었습니다.',
        'A301' => '같은 멱등키로 이미 요청했습니다.',
        'A302' => '발신 프로필을 찾을 수 없습니다.',
        'A303' => '발신 프로필이 사용 가능한 상태가 아닙니다.',
        'A304' => '발신번호를 찾을 수 없습니다.',
        'A305' => '광고 메시지 형식이 잘못되었습니다.',
        'A306' => '080 수신거부번호가 등록되어 있지 않거나 다릅니다.',
        'A307' => '본문이 최대 길이를 넘었습니다.',
        'A308' => '제목이 최대 길이를 넘었습니다.',
        'A309' => 'MMS에 첨부 파일이 필요합니다.',
        'A310' => '야간에는 광고 메시지를 보낼 수 없습니다.',
        'A311' => '본문이 없습니다.',
        'A312' => '요청 본문이나 파라미터가 잘못되었습니다.',
        'A313' => '첨부 파일은 최대 3개까지 보낼 수 있습니다.',
        'A314' => '메시지 타입이 잘못되었습니다.',
        'A315' => '유효하지 않은 카카오 이미지입니다.',
        'A316' => '카카오 이미지의 크기나 비율이 허용 범위를 벗어났습니다.',
        'A317' => '지원하지 않는 카카오 이미지 확장자입니다.',
        'A318' => '수신번호 형식이 잘못되었습니다.',
        'A319' => 'LMS에 제목이 필요합니다.',
        'A322' => '유효하지 않은 첨부 파일입니다.',
        'A323' => '첨부 파일 크기가 허용 범위를 벗어났습니다.',
        'A324' => '지원하지 않는 첨부 파일 확장자입니다.',
        'A325' => '수신거부 인증번호가 등록된 값과 다릅니다.',
        'A342' => '예약 시각의 형식이나 범위가 잘못되었습니다.',
        'A343' => '알림톡 템플릿을 찾을 수 없습니다.',
        'A344' => '알림톡 템플릿 요청값이 잘못되었습니다.',
        'A354' => '요청 전체 크기가 10MB를 넘었습니다.',
        'A400' => '요청 한도를 넘었습니다.',
        'A500' => '캐시 잔액이 부족합니다.',
        'A501' => '워크스페이스에 메시지 단가가 설정되어 있지 않습니다.',
        'A900' => '핵클 내부 서버 오류입니다.',
    ];

    /**
     * @param  string|null  $detail  핵클이 응답한 message. 번호와 키를 가린 값이어야 한다.
     */
    public function __construct(
        private readonly int $statusCode,
        private readonly ?string $errorCode = null,
        ?string $detail = null
    ) {
        $message = self::DESCRIPTIONS[$errorCode ?? ''] ?? '핵클 API가 오류를 응답했습니다.';

        if ($errorCode !== null) {
            $message = "[{$errorCode}] {$message}";
        }

        if ($detail !== null && $detail !== '') {
            $message .= " {$detail}";
        }

        parent::__construct("{$message} (HTTP {$statusCode})", $statusCode);
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function mayHaveBeenAccepted(): bool
    {
        // A501(단가 미설정)은 503 이지만 접수 전에 거절된 요청이다.
        return parent::mayHaveBeenAccepted() || ($this->statusCode >= 500 && $this->errorCode !== 'A501');
    }
}
