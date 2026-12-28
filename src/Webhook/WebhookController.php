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

        $secret = trim((string) ($config['secret'] ?? ''));

        // 비밀값이 비어 있으면 빈 헤더와 같다고 판정될 수 있으므로 비교하기 전에 거부한다.
        if ($secret === '') {
            return 403;
        }

        return hash_equals($secret, trim((string) $request->header('Authorization'))) ? null : 401;
    }

    private function isAllowedIp(?string $ip, #[SensitiveParameter] array $config): bool
    {
        return $ip !== null && IpUtils::checkIp($ip, array_filter((array) ($config['allowed_ips'] ?? [])));
    }

    /** 'false' 나 'off' 같은 문자열도 꺼짐으로 읽는다. */
    public static function isOn(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
