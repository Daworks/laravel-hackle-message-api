<?php

namespace Daworks\HackleMessage\Tests;

use DateTimeImmutable;
use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Daworks\HackleMessage\Exceptions\UnexpectedResponseException;
use Daworks\HackleMessage\Facades\Hackle;
use Daworks\HackleMessage\Sms\SmsMessage;
use Illuminate\Http\UploadedFile;

class SmsTest extends TestCase
{
    public function test_it_sends_an_sms(): void
    {
        $this->fake([$this->accepted('msg_abc')]);

        $response = Hackle::sms()->send(
            (new SmsMessage)->to('010-0000-0001')->content('안녕하세요.')->subject('제목')->idempotencyKey('order-1')
        );

        $this->assertSame('msg_abc', $response->messageKey);
        $this->assertFalse($response->isReserved());
        $this->assertFalse($response->wasAlreadyAccepted());

        $this->assertSame('POST', $this->sent()->getMethod());
        $this->assertSame('https://hackle.invalid/v1/messages/text/send', (string) $this->sent()->getUri());
        $this->assertSame(self::API_KEY, $this->sent()->getHeaderLine('X-HACKLE-API-KEY'));
        $this->assertSame('application/json', $this->sent()->getHeaderLine('Content-Type'));
        $this->assertSame('order-1', $this->sentKey());
        // SMS 는 제목을 쓰지 않으므로 보내지 않는다.
        $this->assertSame([
            'messageType' => 'SMS',
            'sender' => self::FROM,
            'recipient' => self::TO,
            'body' => '안녕하세요.',
        ], $this->sentBody());
    }

    public function test_it_sends_an_advertising_lms(): void
    {
        $this->fake([$this->accepted()]);

        Hackle::sms()->send(
            (new SmsMessage)->type('lms')->contentType('AD')->deferAtNight()->groupKey('group-1')
                ->to(self::TO)->from('02-0000-0009')->subject('(광고) 제목')->content('(광고) 본문')
        );

        $this->assertSame([
            'messageType' => 'LMS',
            'sender' => '0200000009',
            'recipient' => self::TO,
            'body' => '(광고) 본문',
            'title' => '(광고) 제목',
            'isAd' => true,
            'deferAtNight' => true,
            'groupKey' => 'group-1',
        ], $this->sentBody());
    }

    public function test_it_reserves_in_korean_time(): void
    {
        $cases = [
            ['2026-12-31 14:20', 'Asia/Seoul', '2026-12-31 14:20:00'],
            ['2026-12-31 14:20:30', 'Asia/Seoul', '2026-12-31 14:20:30'],
            ['2026-12-31 20:00', 'UTC', '2027-01-01 05:00:00'],
            [new DateTimeImmutable('2026-12-31T00:00:00Z'), 'Asia/Seoul', '2026-12-31 09:00:00'],
        ];

        foreach ($cases as [$time, $zone, $expected]) {
            $this->fake([$this->accepted('msg_r', 201)]);

            $response = Hackle::sms()->send(
                (new SmsMessage)->to(self::TO)->content('예약')->setReserved($time, $zone)
            );

            $this->assertTrue($response->isReserved());
            $this->assertSame('/v1/reservations/text', $this->sent()->getUri()->getPath());
            $this->assertSame($expected, $this->sentBody()['scheduledAt']);
        }
    }

    public function test_it_rejects_invalid_reservation_times(): void
    {
        foreach (['2026-12-31T14:20:00', '2026-02-30 10:00', '내일', ''] as $time) {
            $this->assertInstanceOf(
                InvalidMessageException::class,
                $this->catchException(fn () => (new SmsMessage)->setReserved($time))
            );
        }

        $this->catchException(fn () => (new SmsMessage)->setReserved('2026-12-31 14:20', 'Asia/Nowhere'));
    }

    public function test_it_uploads_mms_files_before_sending(): void
    {
        $this->fake([$this->reply(201, ['fileKey' => 'key-2']), $this->accepted()]);

        Hackle::sms()->send(
            (new SmsMessage)->type('MMS')->to(self::TO)->content(self::CONTENT)->fileKey('key-1')
                ->file('photo.jpg', UploadedFile::fake()->createWithContent('a.jpg', 'image-bytes'))
        );

        $upload = $this->sent(0);
        $this->assertSame('/v1/messages/text/files', $upload->getUri()->getPath());
        $this->assertStringStartsWith('multipart/form-data', $upload->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('name="file"; filename="photo.jpg"', (string) $upload->getBody());
        $this->assertStringContainsString('image-bytes', (string) $upload->getBody());
        $this->assertFalse($upload->hasHeader('X-IDEMPOTENCY-KEY'));

        $this->assertSame(['key-1', 'key-2'], $this->sentBody(1)['attachFileKeys']);
        $this->assertArrayNotHasKey('title', $this->sentBody(1));
    }

    public function test_it_rejects_incomplete_messages_without_sending(): void
    {
        $this->fake([]);

        $base = fn () => (new SmsMessage)->to(self::TO)->content(self::CONTENT);
        $messages = [
            (new SmsMessage)->content(self::CONTENT),
            (new SmsMessage)->to(self::TO),
            (new SmsMessage)->to(self::TO)->content('  '),
            $base()->from(''),
            $base()->type('RCS'),
            $base()->type('LMS'),
            $base()->type('MMS'),
            $base()->fileKey('key'),
            $base()->type('MMS')->fileKey('1')->fileKey('2')->fileKey('3')->fileKey('4'),
            $base()->idempotencyKey('한글키'),
            $base()->idempotencyKey(str_repeat('a', 65)),
            $base()->idempotencyKey("key\n"),
            $base()->idempotencyKey(''),
        ];

        foreach ($messages as $index => $message) {
            $this->assertInstanceOf(
                InvalidMessageException::class,
                $this->catchException(fn () => Hackle::sms()->send($message)),
                "메시지 {$index}"
            );
        }

        $this->catchException(fn () => (new SmsMessage)->contentType('ETC'));
        $this->catchException(fn () => (new SmsMessage)->file('a.jpg', '/no/such/file.jpg'));
        $this->assertSame([], $this->history);
    }

    public function test_an_invalid_key_is_rejected_before_uploading(): void
    {
        foreach (['한글키', str_repeat('a', 65), "key\n", ''] as $key) {
            $this->fake([$this->reply(201, ['fileKey' => 'key-1']), $this->accepted()]);

            $this->assertInstanceOf(InvalidMessageException::class, $this->catchException(
                fn () => Hackle::sms()->send(
                    (new SmsMessage)->type('MMS')->to(self::TO)->content(self::CONTENT)->file('a.jpg', __FILE__)
                        ->idempotencyKey($key)
                )
            ));
            $this->assertSame([], $this->history);
        }
    }

    public function test_a_failed_upload_stops_the_send_and_finished_uploads_are_reused(): void
    {
        $message = (new SmsMessage)->type('MMS')->to(self::TO)->content(self::CONTENT)
            ->file('a.jpg', __FILE__)->file('b.jpg', __FILE__);

        $this->fake([$this->reply(201, ['fileKey' => 'key-1']), $this->reply(400, ['code' => 'A322'])]);
        $this->assertSame('A322', $this->catchException(fn () => Hackle::sms()->send($message))->getErrorCode());
        $this->assertCount(2, $this->history);

        $this->fake([$this->reply(201, ['fileKey' => 'key-2']), $this->accepted()]);
        Hackle::sms()->send($message);
        $this->assertSame(['key-1', 'key-2'], $this->sentBody(1)['attachFileKeys']);
    }

    public function test_a_dumped_message_hides_its_contents(): void
    {
        $message = (new SmsMessage)->type('MMS')->to(self::TO)->subject(self::CONTENT)->content(self::CONTENT)
            ->file('a.jpg', __FILE__);

        ob_start();
        var_dump($message);
        $dumped = ob_get_clean() . print_r($message, true) . $this->dumped($message);

        $this->assertHidden($dumped);
        $this->assertStringNotContainsString('<?php', $dumped);
        $this->assertStringContainsString('MMS', $dumped);
    }

    public function test_a_message_has_only_one_recipient(): void
    {
        $message = (new SmsMessage)->to(self::TO)->to('010-0000-0001');

        $this->assertInstanceOf(
            InvalidMessageException::class,
            $this->catchException(fn () => $message->to('01000000002'))
        );
        $this->assertSame(self::TO, $message->getRecipient());
    }

    public function test_it_lists_senders(): void
    {
        $this->fake([$this->reply(200, [
            ['senderNumber' => self::FROM, 'status' => 'ACTIVE', 'createdAt' => '2026-06-24T02:28:48'],
        ])]);

        $senders = Hackle::sms()->senders();

        $this->assertSame('/v1/messages/text/senders', $this->sent()->getUri()->getPath());
        $this->assertCount(1, $senders);
        $this->assertSame(self::FROM, $senders[0]->senderNumber);
        $this->assertSame('ACTIVE', $senders[0]['status']);
    }

    public function test_it_rejects_responses_without_the_expected_key(): void
    {
        $this->fake([$this->reply(200, [])]);
        $e = $this->catchException(
            fn () => Hackle::sms()->send((new SmsMessage)->to(self::TO)->content(self::CONTENT))
        );
        $this->assertInstanceOf(UnexpectedResponseException::class, $e);
        $this->assertTrue($e->mayHaveBeenAccepted());

        $this->fake([$this->reply(201, [])]);
        $this->assertInstanceOf(
            UnexpectedResponseException::class,
            $this->catchException(fn () => Hackle::sms()->uploadFile('a.jpg', 'bytes'))
        );
    }
}
