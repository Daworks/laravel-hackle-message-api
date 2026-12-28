<?php

namespace Daworks\HackleMessage\Exceptions;

use Illuminate\Http\Response;

/**
 * 웹훅 본문에서 발송 결과를 읽을 수 없는 경우. 본문은 메시지에 넣지 않는다.
 *
 * 라라벨이 이 예외를 기록하고 400 으로 응답하므로 핵클은 같은 결과를 다시 보낸다.
 */
class InvalidWebhookException extends HackleException
{
    public function render(): Response
    {
        return new Response('', 400);
    }
}
