<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\Exceptions\ApiException;
use Daworks\HackleMessage\Exceptions\ConfigurationException;
use Daworks\HackleMessage\Exceptions\DuplicateRequestException;
use Daworks\HackleMessage\Exceptions\HackleException;
use Daworks\HackleMessage\Exceptions\NoResponseException;
use Daworks\HackleMessage\Exceptions\RateLimitException;
use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Daworks\HackleMessage\Facades\Hackle;
use Daworks\HackleMessage\HackleClient;
use Daworks\HackleMessage\Responses\SendResponse;
use Daworks\HackleMessage\Sms\SmsMessage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

class ErrorHandlingTest extends TestCase
{
    private function send(): SendResponse
    {
        return Hackle::sms()->send((new SmsMessage)->to(self::TO)->content('본문'));
    }

    private function sendAndCatch(): HackleException
    {
        return $this->catchException(fn () => $this->send());
    }

    /** 실제 Guzzle 예외처럼 메시지와 요청에 키와 번호가 들어 있는 타임아웃. */
    private function timeout(): ConnectException
    {
        return new ConnectException(
            'cURL error 28: Operation timed out for ' . self::API_KEY . ' ' . self::TO,
            new Request('POST', 'https://hackle.invalid', ['X-HACKLE-API-KEY' => self::API_KEY], self::TO)
        );
    }

    private function rateLimited(?string $retryAfter): Response
    {
        return $this->reply(
            429,
            ['code' => 'A400', 'message' => 'Rate limit exceeded'],
            $retryAfter === null ? [] : ['Retry-After' => $retryAfter]
        );
    }

    private function setConfig(string $key, mixed $value): void
    {
        $this->app['config']->set("hackle-message.{$key}", $value);
        $this->app->forgetInstance(HackleClient::class);
        $this->app->forgetInstance(\Daworks\HackleMessage\Sms\Sms::class);
        $this->app->forgetInstance(\Daworks\HackleMessage\HackleManager::class);
        Hackle::clearResolvedInstances();
    }

    public function test_rejections_carry_the_error_code_and_are_not_retried(): void
    {
        foreach ([[400, 'A304'], [401, 'A101'], [402, 'A500'], [403, 'A310'], [503, 'A501']] as [$status, $code]) {
            $this->fake([$this->reply($status, ['code' => $code])]);

            $e = $this->sendAndCatch();

            $this->assertInstanceOf(ApiException::class, $e);
            $this->assertSame($code, $e->getErrorCode());
            $this->assertSame($status, $e->getStatusCode());
            $this->assertFalse($e->mayHaveBeenAccepted());
            $this->assertStringContainsString("[{$code}]", $e->getMessage());
            $this->assertCount(1, $this->history);
        }
    }

    public function test_server_errors_on_send_are_not_retried(): void
    {
        foreach ([$this->reply(500, ['code' => 'A900']), new Response(502, [], '<html>')] as $response) {
            $this->fake([$response]);

            $e = $this->sendAndCatch();

            $this->assertTrue($e->mayHaveBeenAccepted());
            $this->assertCount(1, $this->history);
        }
    }

    public function test_error_messages_hide_the_key_and_phone_numbers(): void
    {
        $this->fake([$this->reply(400, [
            'code' => 'A312',
            'message' => 'size must be between 1 and 100: 번호01000000001 010-0000-0001 +82 10 0000 0001 ' . self::API_KEY,
        ])]);

        $e = $this->sendAndCatch();

        $this->assertStringContainsString('size must be between 1 and 100', $e->getMessage());
        $this->assertStringNotContainsString('0000', $e->getMessage());
    }

    public function test_the_client_does_not_expose_the_key_when_dumped(): void
    {
        $this->assertStringNotContainsString(self::API_KEY, print_r($this->app->make(HackleClient::class), true));
    }

    public function test_no_response_is_retried_with_the_same_idempotency_key(): void
    {
        $this->fake([$this->timeout(), $this->accepted('msg_2')]);

        $this->assertSame('msg_2', $this->send()->messageKey);
        $this->assertCount(2, $this->history);
        $this->assertNotSame('', $this->sentKey(0));
        $this->assertSame($this->sentKey(0), $this->sentKey(1));
    }

    public function test_no_response_twice_is_reported_as_unknown(): void
    {
        $this->fake([$this->timeout(), $this->timeout()]);

        $e = $this->sendAndCatch();

        $this->assertInstanceOf(NoResponseException::class, $e);
        $this->assertTrue($e->mayHaveBeenAccepted());
        $this->assertNull($e->getStatusCode());
        $this->assertStringContainsString('cURL 28', $e->getMessage());
    }

    public function test_a_duplicate_after_no_response_means_it_was_already_accepted(): void
    {
        $this->fake([$this->timeout(), $this->reply(409, ['code' => 'A301'])]);

        $response = $this->send();

        $this->assertTrue($response->wasAlreadyAccepted());
        $this->assertNull($response->messageKey);
    }

    public function test_other_duplicates_are_exceptions(): void
    {
        $this->fake([$this->reply(409, ['code' => 'A301'])]);
        $e = $this->sendAndCatch();
        $this->assertInstanceOf(DuplicateRequestException::class, $e);
        $this->assertTrue($e->mayHaveBeenAccepted());

        // 429 로 거절된 요청은 접수되지 않았으므로 성공으로 보지 않는다.
        $this->fake([$this->rateLimited('1'), $this->reply(409, ['code' => 'A301'])]);
        $this->assertInstanceOf(DuplicateRequestException::class, $this->sendAndCatch());
    }

    public function test_rate_limits_wait_for_retry_after(): void
    {
        $this->fake([$this->rateLimited('3'), $this->accepted()]);

        $this->send();

        $this->assertSame([3.0], $this->sleeps);
        $this->assertSame($this->sentKey(0), $this->sentKey(1));
    }

    public function test_long_or_missing_retry_after_is_thrown(): void
    {
        foreach ([['30', 30], [null, null], ['soon', null]] as [$header, $expected]) {
            $this->fake([$this->rateLimited($header)]);

            $e = $this->sendAndCatch();

            $this->assertInstanceOf(RateLimitException::class, $e);
            $this->assertSame($expected, $e->getRetryAfter());
            $this->assertFalse($e->mayHaveBeenAccepted());
            $this->assertSame([], $this->sleeps);
        }
    }

    public function test_retries_can_be_disabled(): void
    {
        $this->setConfig('retry_times', '0');
        $this->fake([$this->timeout()]);

        $this->sendAndCatch();

        $this->assertCount(1, $this->history);
    }

    public function test_queries_are_retried_on_server_errors(): void
    {
        $this->fake([$this->reply(500, ['code' => 'A900']), $this->reply(200, [])]);

        $this->assertSame([], Hackle::sms()->senders());
        $this->assertCount(2, $this->history);
    }

    public function test_uploads_are_not_retried_without_a_response(): void
    {
        $this->fake([$this->timeout()]);
        $this->catchException(fn () => Hackle::sms()->uploadFile('a.jpg', 'bytes'));
        $this->assertCount(1, $this->history);

        $this->fake([$this->rateLimited('1'), $this->reply(201, ['fileKey' => 'key'])]);
        $this->assertSame('key', Hackle::sms()->uploadFile('a.jpg', 'bytes'));
        $this->assertStringContainsString('bytes', (string) $this->sent(1)->getBody());
    }

    public function test_redirects_are_not_followed(): void
    {
        $this->fake([new Response(302, ['Location' => 'https://other.invalid'])]);

        $this->assertSame(302, $this->sendAndCatch()->getStatusCode());
        $this->assertCount(1, $this->history);
    }

    public function test_unreadable_success_is_reported_as_unknown(): void
    {
        $this->fake([new Response(200, [], 'OK')]);

        $e = $this->sendAndCatch();

        $this->assertInstanceOf(UnexpectedResponseException::class, $e);
        $this->assertTrue($e->mayHaveBeenAccepted());
    }

    public function test_missing_or_unsafe_configuration_is_rejected_when_sending(): void
    {
        foreach ([['api_key', null], ['api_key', ' '], ['base_url', 'http://hackle.invalid']] as [$key, $value]) {
            $this->setConfig('api_key', self::API_KEY);
            $this->setConfig($key, $value);
            $this->fake([]);

            $this->assertInstanceOf(ConfigurationException::class, $this->sendAndCatch());
            $this->assertSame([], $this->history);
        }
    }
}
