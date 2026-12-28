<?php

namespace Daworks\HackleMessage\Webhook;

use Daworks\HackleMessage\Events\DeliveryReportReceived;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * 핵클의 웹훅 리포트를 받아 이벤트를 발생시킨다.
 *
 * 핵클은 200, 201, 202 가 아닌 응답을 받으면 최대 5회 다시 보낸다. 그래서 동기 리스너까지
 * 모두 끝났을 때만 200 을 돌려주고, 리스너의 예외는 잡지 않아 500 이 되게 한다.
 *
 * @see https://message-docs.hackle.io/result/api-results/webhook-report
 */
class WebhookController
{
    public function __construct(private readonly Repository $config, private readonly Dispatcher $events)
    {
    }

    /** @throws \Daworks\HackleMessage\Exceptions\InvalidWebhookException */
    public function __invoke(#[SensitiveParameter] Request $request): Response
    {
        // 인증은 바꿀 수 있는 미들웨어 목록에 두지 않고 여기에서 항상 한다.
        $status = $this->rejectionStatus($request);

        if ($status !== null) {
            return new Response('', $status);
        }

        $this->events->dispatch(new DeliveryReportReceived(DeliveryReport::fromJson($request->getContent())));

        return new Response('', 200);
    }

    /** 거부할 요청이면 응답할 상태 코드, 받아도 되는 요청이면 null. */
    private function rejectionStatus(#[SensitiveParameter] Request $request): ?int
    {
        $config = (array) $this->config->get('hackle-message.webhook');

        // 경로를 캐시한 뒤에 웹훅을 끄면 경로는 남아 있다.
        if (! self::isOn($config['enabled'] ?? null)) {
            return 404;
        }

        if (self::isOn($config['verify_ip'] ?? null) && ! $this->isAllowedIp($request->ip(), $config)) {
            return 403;
        }

        $secret = $config['secret'] ?? null;

        // 문자열로 바꾸면 true 는 '1', 배열은 'Array' 가 되어 추측할 수 있는 비밀값이 된다.
        // 빈 비밀값은 빈 헤더와 같다고 판정되므로, 둘 다 비교하기 전에 거부한다.
        if (! is_string($secret) || trim($secret) === '') {
            return 403;
        }

        // 헤더가 여러 개면 어느 값을 믿어야 할지 알 수 없으므로 거부한다.
        $values = $request->headers->all('Authorization');

        if (count($values) !== 1 || ! is_string($values[0] ?? null)) {
            return 401;
        }

        return hash_equals(trim($secret), trim($values[0])) ? null : 401;
    }

    private function isAllowedIp(?string $ip, #[SensitiveParameter] array $config): bool
    {
        $allowed = array_filter((array) ($config['allowed_ips'] ?? []), 'is_string');

        return $ip !== null && IpUtils::checkIp($ip, array_filter(array_map('trim', $allowed)));
    }

    /** 'false' 나 'off' 같은 문자열도 꺼짐으로 읽는다. */
    public static function isOn(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
