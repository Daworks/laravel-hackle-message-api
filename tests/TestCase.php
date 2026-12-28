<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\Exceptions\HackleException;
use Daworks\HackleMessage\HackleClient;
use Daworks\HackleMessage\HackleMessageServiceProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

abstract class TestCase extends BaseTestCase
{
    protected const API_KEY = 'fake-api-key-for-tests';

    protected const TO = '01000000001';

    protected const FROM = '0200000000';

    protected const CONTENT = '가짜 문구입니다.';

    /** @var array 실제로 전송된 요청 기록 */
    protected array $history = [];

    /** @var float[] 재시도 전 대기한 시간 */
    protected array $sleeps = [];

    protected function getPackageProviders($app): array
    {
        return [HackleMessageServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('hackle-message.api_key', self::API_KEY);
        $app['config']->set('hackle-message.sms_from', '02-0000-0000');
        $app['config']->set('hackle-message.profile_key', 'fake-profile');
        // 가짜 응답이 연결되지 않아도 실제 API 를 호출하지 않게 한다.
        $app['config']->set('hackle-message.base_url', 'https://hackle.invalid');
    }

    /** @param  array  $responses  순서대로 돌려줄 응답이나 예외 */
    protected function fake(array $responses): void
    {
        $this->history = [];
        $this->sleeps = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $this->app->make(HackleClient::class)
            ->setHttpClient(new Client(['handler' => $stack]))
            ->setSleeper(function (float $seconds): void {
                $this->sleeps[] = $seconds;
            });
    }

    protected function reply(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, $headers, json_encode($body));
    }

    protected function accepted(string $messageKey = 'msg_1', int $status = 200): Response
    {
        return $this->reply($status, ['messageKey' => $messageKey]);
    }

    protected function sent(int $index = 0): RequestInterface
    {
        $this->assertArrayHasKey($index, $this->history, '요청이 전송되지 않았습니다.');

        return $this->history[$index]['request'];
    }

    protected function sentBody(int $index = 0): array
    {
        return json_decode((string) $this->sent($index)->getBody(), true);
    }

    protected function sentKey(int $index = 0): string
    {
        return $this->sent($index)->getHeaderLine('X-IDEMPOTENCY-KEY');
    }

    protected function catchException(callable $callback): HackleException
    {
        try {
            $callback();
        } catch (HackleException $e) {
            $this->assertNoSecrets($e);

            return $e;
        }

        $this->fail('예외가 발생하지 않았습니다.');
    }

    /** 예외를 기록하거나 덤프해도 API 키와 전화번호가 나오지 않는지 확인한다. */
    protected function assertNoSecrets(\Throwable $e): void
    {
        $this->assertNull($e->getPrevious());

        $this->assertHidden((string) $e);
        $this->assertSame('0', ini_get('zend.exception_ignore_args'));

        // 앱과 라라벨의 프레임에는 수신자 모델이 그대로 있으므로 이 패키지의 프레임만 확인한다.
        foreach ($e->getTrace() as $frame) {
            $class = $frame['class'] ?? '';

            if (str_starts_with($class, 'Daworks\\HackleMessage\\') && ! str_starts_with($class, __NAMESPACE__)) {
                $this->assertHidden(print_r($frame['args'] ?? [], true));

                foreach ($frame['args'] ?? [] as $argument) {
                    // print_r() 는 스트림의 내용을 보여 주지 않으므로 객체 자체가 없는지 확인한다.
                    $this->assertNotInstanceOf(MessageInterface::class, $argument);
                }
            }
        }
    }

    /** 라라벨의 dump() 와 dd() 가 출력하는 내용. */
    protected function dumped(mixed $value): string
    {
        return (new CliDumper)->dump((new VarCloner)->cloneVar($value), true);
    }

    protected function assertHidden(string $text): void
    {
        foreach ([self::API_KEY, self::TO, '010-0000-0001', self::FROM, self::CONTENT] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }
}
