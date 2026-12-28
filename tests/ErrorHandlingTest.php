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
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

class ErrorHandlingTest extends TestCase
{
    private function send(): SendResponse
    {
        return Hackle::sms()->send((new SmsMessage)->to(self::TO)->content(self::CONTENT));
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
        $client = $this->app->make(HackleClient::class);

        $this->assertStringNotContainsString(self::API_KEY, print_r($client, true));
        // dump() 와 dd() 는 __debugInfo() 가 있어도 원래 프로퍼티를 함께 보여 준다.
        $this->assertStringNotContainsString(
            self::API_KEY,
            (new CliDumper)->dump((new VarCloner)->cloneVar($client), true)
        );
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

    /** 무응답이 한 번이라도 있었으면 마지막 응답이 무엇이든 접수되었을 가능성이 남는다. */
    public function test_a_lost_response_is_remembered_across_mixed_retries(): void
    {
        $lost = $this->timeout();
        $limited = fn () => $this->rateLimited('1');
        $error = fn (int $status, string $code) => $this->reply($status, ['code' => $code]);

        // [재시도 횟수, 응답 순서, 예외, 접수 가능성]
        $cases = [
            '무응답, 429' => [1, [$lost, $limited()], RateLimitException::class, true],
            '무응답, 기다릴 수 없는 429' => [2, [$lost, $this->rateLimited('30')], RateLimitException::class, true],
            '무응답, 400' => [1, [$lost, $error(400, 'A312')], ApiException::class, true],
            '무응답, 402' => [1, [$lost, $error(402, 'A500')], ApiException::class, true],
            '무응답, 500' => [1, [$lost, $error(500, 'A900')], ApiException::class, true],
            '무응답, 503 단가 미설정' => [1, [$lost, $error(503, 'A501')], ApiException::class, true],
            '무응답, 429, 429' => [2, [$lost, $limited(), $limited()], RateLimitException::class, true],
            '무응답, 429, 400' => [2, [$lost, $limited(), $error(400, 'A312')], ApiException::class, true],
            '무응답, 429, 500' => [2, [$lost, $limited(), $error(500, 'A900')], ApiException::class, true],
            '429, 무응답' => [1, [$limited(), $lost], NoResponseException::class, true],
            '429, 무응답, 429' => [2, [$limited(), $lost, $limited()], RateLimitException::class, true],
            '429, 429' => [1, [$limited(), $limited()], RateLimitException::class, false],
            '429, 400' => [1, [$limited(), $error(400, 'A312')], ApiException::class, false],
            '429, 500' => [1, [$limited(), $error(500, 'A900')], ApiException::class, true],
            '429, 429, 409' => [2, [$limited(), $limited(), $error(409, 'A301')], DuplicateRequestException::class, true],
        ];

        foreach ($cases as $name => [$retryTimes, $responses, $exception, $mayHaveBeenAccepted]) {
            $this->setConfig('retry_times', $retryTimes);
            $this->fake($responses);

            $e = $this->sendAndCatch();

            $this->assertInstanceOf($exception, $e, $name);
            $this->assertSame($mayHaveBeenAccepted, $e->mayHaveBeenAccepted(), $name);
            $this->assertSameKeyForAll(count($responses), $name);
        }
    }

    public function test_a_duplicate_after_any_lost_response_means_it_was_already_accepted(): void
    {
        $lost = $this->timeout();
        $limited = fn () => $this->rateLimited('1');

        foreach ([
            '무응답, 429, 409' => [$lost, $limited()],
            '무응답, 429, 429, 409' => [$lost, $limited(), $limited()],
            '429, 무응답, 409' => [$limited(), $lost],
            '무응답, 무응답, 409' => [$lost, $lost],
        ] as $name => $responses) {
            $this->setConfig('retry_times', count($responses));
            $this->fake([...$responses, $this->reply(409, ['code' => 'A301'])]);

            $this->assertTrue($this->send()->wasAlreadyAccepted(), $name);
            $this->assertSameKeyForAll(count($responses) + 1, $name);
        }

        // 첫 요청이 핵클에 닿지 않았던 경우에는 평소처럼 접수된다.
        $this->fake([$lost, $limited(), $this->accepted('msg_3')]);
        $response = $this->send();
        $this->assertSame('msg_3', $response->messageKey);
        $this->assertFalse($response->wasAlreadyAccepted());
        $this->assertSame([0.5, 1.0], $this->sleeps);
    }

    private function assertSameKeyForAll(int $requests, string $name): void
    {
        $this->assertCount($requests, $this->history, $name);
        $this->assertCount(1, array_unique(array_map(fn ($i) => $this->sentKey($i), range(0, $requests - 1))), $name);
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

    public function test_malformed_query_and_image_responses_are_rejected(): void
    {
        $senders = fn () => Hackle::sms()->senders();
        $profiles = fn () => Hackle::alimTalk()->senderProfiles();
        $templates = fn () => Hackle::alimTalk()->templates();
        $template = fn () => Hackle::alimTalk()->template('T1');
        $histories = fn () => Hackle::alimTalk()->reviewHistories('T1');
        $categories = fn () => Hackle::alimTalk()->templateCategories();
        $image = fn () => Hackle::alimTalk()->uploadImage('a.jpg', 'bytes');
        $cases = [];

        // 성공 상태 코드에 담긴 오류는 빈 목록이나 항목 하나로 보이면 안 된다.
        foreach ([$senders, $profiles, $templates, $template, $histories, $categories, $image] as $call) {
            $cases[] = [$call, ['code' => 'A900', 'message' => 'Internal server error']];
            $cases[] = [$call, ['error' => ['code' => 'X']]];
        }

        array_push(
            $cases,
            [$senders, [['senderNumber' => self::FROM], 'text']],
            [$senders, [['senderNumber' => ['x']]]],
            [$profiles, [['profileKey' => ['x']]]],
            [$profiles, [['categoryCodes' => '001']]],
            [$templates, ['content' => ['error' => ['code' => 'X']]]],
            [$templates, ['content' => [['templateCode' => ['x']]]]],
            [$templates, ['content' => [], 'page' => 'text']],
            [$templates, ['content' => [], 'page' => ['totalElements' => ['x']]]],
            [$template, ['template' => []]],
            [$template, ['template' => ['templateCode' => 'T1'], 'detail' => 'text']],
            [$categories, ['categories' => ['error' => ['code' => 'X']]]],
            [$image, ['templateImageUrl' => '']],
            [$image, ['templateImageUrl' => ['x']]],
        );

        foreach ($cases as $index => [$call, $body]) {
            $status = $call === $image ? 201 : 200;
            $this->fake([$this->reply($status, $body)]);

            try {
                $call();
                $caught = null;
            } catch (\Throwable $caught) {
            }

            $this->assertInstanceOf(UnexpectedResponseException::class, $caught, "{$index}: " . json_encode($body));
            $this->assertSame($status, $caught->getStatusCode());
        }
    }

    public function test_empty_lists_are_valid(): void
    {
        $this->fake([
            $this->reply(200, []),
            $this->reply(200, []),
            $this->reply(200, ['content' => [], 'page' => ['totalElements' => 0]]),
            $this->reply(200, []),
            $this->reply(200, ['categories' => []]),
        ]);

        $this->assertSame([], Hackle::sms()->senders());
        $this->assertSame([], Hackle::alimTalk()->senderProfiles());
        $this->assertCount(0, Hackle::alimTalk()->templates());
        $this->assertSame([], Hackle::alimTalk()->reviewHistories('T1'));
        $this->assertSame([], Hackle::alimTalk()->templateCategories());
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
