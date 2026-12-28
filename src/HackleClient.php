<?php

namespace Daworks\HackleMessage;

use Closure;
use Daworks\HackleMessage\Exceptions\ApiException;
use Daworks\HackleMessage\Exceptions\ConfigurationException;
use Daworks\HackleMessage\Exceptions\DuplicateRequestException;
use Daworks\HackleMessage\Exceptions\HackleException;
use Daworks\HackleMessage\Exceptions\NoResponseException;
use Daworks\HackleMessage\Exceptions\RateLimitException;
use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Daworks\HackleMessage\Responses\SendResponse;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * 핵클 메시지 API 의 HTTP 요청, 재시도, 오류 변환을 맡는다.
 *
 * 라라벨 Http 클라이언트는 요청 헤더와 본문을 이벤트로 내보내 Telescope 같은
 * 도구에 API 키와 수신번호가 남을 수 있으므로 Guzzle 을 직접 쓴다.
 */
class HackleClient
{
    public const BASE_URL = 'https://message-api.hackle.io';

    /** 연결 오류 뒤 다시 시도하기 전에 기다리는 시간(초). */
    private const RETRY_DELAY = 0.5;

    /** 멱등키는 10분 동안 유효하다. 여유를 두고 이 시간(초)이 지나면 재시도하지 않는다. */
    private const IDEMPOTENCY_WINDOW = 540;

    /** dump() 와 dd() 에서도 값이 드러나지 않게 감싼다. */
    private SensitiveParameterValue $apiKey;

    private string $baseUrl;

    private int $retryTimes;

    private int $retryMaxWait;

    private ClientInterface $http;

    /** @var \Closure(float): void */
    private Closure $sleeper;

    public function __construct(#[SensitiveParameter] array $config)
    {
        // 설정이 비어 있어도 객체는 만든다. 오류는 실제로 요청할 때 알린다.
        $this->apiKey = new SensitiveParameterValue(trim((string) ($config['api_key'] ?? '')));
        $this->baseUrl = rtrim((string) ($config['base_url'] ?? '') ?: self::BASE_URL, '/');
        $this->retryTimes = max(0, (int) self::number($config['retry_times'] ?? null, 1));
        $this->retryMaxWait = max(0, (int) self::number($config['retry_max_wait'] ?? null, 5));

        $this->http = new Client([
            'connect_timeout' => self::number($config['http_connect_timeout'] ?? null, 5),
            'timeout' => self::number($config['http_timeout'] ?? null, 10),
        ]);

        $this->sleeper = static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /** HTTP 클라이언트를 교체한다. 테스트에서 응답을 대체할 때 사용한다. */
    public function setHttpClient(ClientInterface $http): static
    {
        $this->http = $http;

        return $this;
    }

    /**
     * 재시도 전 대기 방법을 교체한다. 테스트에서 사용한다.
     *
     * @param  \Closure(float): void  $sleeper
     */
    public function setSleeper(Closure $sleeper): static
    {
        $this->sleeper = $sleeper;

        return $this;
    }

    /**
     * 메시지 발송 또는 예약을 요청한다.
     *
     * 응답을 받지 못하면 같은 멱등키로 다시 시도한다. 키를 주지 않으면 이 호출
     * 안에서만 유효한 키를 만든다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function send(
        string $path,
        #[SensitiveParameter] array $body,
        ?string $idempotencyKey = null
    ): SendResponse {
        $idempotencyKey ??= (string) Str::uuid();
        IdempotencyKey::assertValid($idempotencyKey);

        $reserved = isset($body['scheduledAt']);
        $afterNoResponse = false;

        try {
            $payload = $this->request('POST', $path, [
                'json' => $body,
                'headers' => ['X-IDEMPOTENCY-KEY' => $idempotencyKey],
            ], retryNoResponse: true, afterNoResponse: $afterNoResponse);
        } catch (HackleException $e) {
            if (! $afterNoResponse) {
                throw $e;
            }

            // 앞선 시도에서 응답만 받지 못했고, 그 요청은 이미 접수되었다는 뜻이다.
            if ($e instanceof DuplicateRequestException) {
                return new SendResponse([], $reserved, true);
            }

            // 마지막 시도가 거절되었어도 응답을 받지 못한 시도는 접수되었을 수 있다.
            throw $e->markAsPossiblyAccepted();
        }

        if (! is_string($payload['messageKey'] ?? null) || $payload['messageKey'] === '') {
            throw new UnexpectedResponseException($reserved ? 201 : 200);
        }

        return new SendResponse($payload, $reserved);
    }

    /**
     * 조회 API 를 호출한다. 배열 값은 같은 이름의 파라미터를 반복해서 보낸다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function get(string $path, array $query = []): array
    {
        $pairs = [];

        foreach ($query as $name => $values) {
            foreach (is_array($values) ? $values : [$values] as $value) {
                if ($value !== null && $value !== '') {
                    $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $value);
                }
            }
        }

        return $this->request(
            'GET',
            $path . ($pairs === [] ? '' : '?' . implode('&', $pairs)),
            [],
            retryNoResponse: true,
            retryServerError: true
        );
    }

    /**
     * 파일을 업로드한다. 업로드 API 는 멱등키를 지원하지 않는다.
     *
     * @throws \Daworks\HackleMessage\Exceptions\HackleException
     */
    public function upload(
        string $path,
        string $field,
        string $fileName,
        #[SensitiveParameter] string $contents
    ): array {
        return $this->request('POST', $path, [
            'multipart' => [['name' => $field, 'contents' => $contents, 'filename' => $fileName]],
        ]);
    }

    private function request(
        string $method,
        string $path,
        #[SensitiveParameter] array $options,
        bool $retryNoResponse = false,
        bool $retryServerError = false,
        bool &$afterNoResponse = false
    ): array {
        $this->assertConfigured();

        $options['headers'] = ($options['headers'] ?? []) + [
            'X-HACKLE-API-KEY' => $this->apiKey->getValue(),
            'Accept' => 'application/json',
        ];
        $options['http_errors'] = false;
        // 리다이렉트를 따라가면 API 키가 다른 호스트로 전달될 수 있다.
        $options['allow_redirects'] = false;

        $startedAt = microtime(true);

        for ($retriesLeft = $this->retryTimes; ; $retriesLeft--) {
            $response = null;
            $curlError = null;

            try {
                $response = $this->http->request($method, $this->baseUrl . $path, $options);
            } catch (GuzzleException $e) {
                // 원래 메시지에는 주소가, 예외 객체에는 요청 전체가 들어 있어 오류 번호만 남긴다.
                $curlError = preg_match('/cURL error (\d+)/', $e->getMessage(), $matches) ? $matches[1] : '';
            }

            if ($response === null) {
                $error = new NoResponseException(
                    '핵클 API의 응답을 받지 못했습니다.' . ($curlError ? " (cURL {$curlError})" : '')
                );
                $wait = $retryNoResponse ? self::RETRY_DELAY : null;
            } elseif ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                return $this->decode($response);
            } else {
                $error = $this->toException($response);
                $wait = $this->retryDelay($error, $retryServerError);
            }

            if (
                $wait === null
                || $retriesLeft <= 0
                || microtime(true) - $startedAt + $wait > self::IDEMPOTENCY_WINDOW
            ) {
                throw $error;
            }

            $afterNoResponse = $afterNoResponse || $response === null;

            ($this->sleeper)($wait);
        }
    }

    /** 다시 시도하기 전에 기다릴 시간(초). 다시 시도하면 안 되는 오류는 null. */
    private function retryDelay(ApiException $error, bool $retryServerError): ?float
    {
        if ($error instanceof RateLimitException) {
            $retryAfter = $error->getRetryAfter();

            return $retryAfter !== null && $retryAfter <= $this->retryMaxWait ? (float) $retryAfter : null;
        }

        return $retryServerError && $error->getErrorCode() === 'A900' ? self::RETRY_DELAY : null;
    }

    private function toException(#[SensitiveParameter] ResponseInterface $response): ApiException
    {
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        $code = is_array($body) && is_string($body['code'] ?? null) ? $this->mask($body['code']) : null;
        $detail = is_array($body) && is_string($body['message'] ?? null) ? $this->mask($body['message']) : null;

        if ($status === 429) {
            $retryAfter = trim($response->getHeaderLine('Retry-After'));

            return new RateLimitException(
                $status,
                $code,
                $detail,
                ctype_digit($retryAfter) ? (int) $retryAfter : null
            );
        }

        return $code === 'A301'
            ? new DuplicateRequestException($status, $code, $detail)
            : new ApiException($status, $code, $detail);
    }

    /** API 키와 전화번호로 보이는 숫자열을 가린다. */
    private function mask(#[SensitiveParameter] string $text): string
    {
        $text = str_replace($this->apiKey->getValue(), '[가림]', $text);

        return preg_replace('/\+?\d(?:[\s.()-]*\d){7,}/', '[가림]', $text) ?? '';
    }

    private function decode(#[SensitiveParameter] ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true);

        if (! is_array($decoded)) {
            throw new UnexpectedResponseException($response->getStatusCode());
        }

        return $decoded;
    }

    private function assertConfigured(): void
    {
        if ($this->apiKey->getValue() === '') {
            throw new ConfigurationException('핵클 메시지 API 키가 설정되지 않았습니다. (HACKLE_MESSAGE_API_KEY)');
        }

        if (stripos($this->baseUrl, 'https://') !== 0) {
            throw new ConfigurationException('핵클 메시지 API 주소는 https:// 로 시작해야 합니다. (HACKLE_MESSAGE_BASE_URL)');
        }
    }

    /** env() 값은 문자열로 들어오지만 Guzzle 8 은 타임아웃에 숫자만 받는다. */
    private static function number(mixed $value, int $default): int|float
    {
        return is_numeric($value) ? $value + 0 : $default;
    }
}
