<?php

namespace Daworks\HackleMessage\Tests;

use Daworks\HackleMessage\AlimTalk\AlimTalkMessage;
use Daworks\HackleMessage\Exceptions\InvalidMessageException;
use Daworks\HackleMessage\Facades\Hackle;
use Daworks\HackleMessage\Sms\SmsMessage;

class AlimTalkTest extends TestCase
{
    public function test_it_sends_a_full_text_message(): void
    {
        $this->fake([$this->accepted()]);

        $button = ['type' => 'WL', 'name' => '배송 조회', 'linkMo' => 'https://example.com'];

        Hackle::alimTalk()->send(
            (new AlimTalkMessage)->templateCode('T1')->to('010-0000-0001')->content(self::CONTENT)
                ->title('강조')->header('헤더')->item(['list' => []])->highlight(['title' => '하이라이트'])
                ->representLink(['linkMo' => 'https://example.com'])
                ->addButton($button)->addQuickReply($button)->groupKey('group-1')
        );

        $this->assertSame('/v1/messages/kakao/alimtalk/send', $this->sent()->getUri()->getPath());
        $this->assertSame([
            'profileKey' => 'fake-profile',
            'recipient' => self::TO,
            'content' => [
                'templateCode' => 'T1',
                'message' => self::CONTENT,
                'templateTitle' => '강조',
                'templateHeader' => '헤더',
                'templateItem' => ['list' => []],
                'templateHighlight' => ['title' => '하이라이트'],
                'templateRepresentLink' => ['linkMo' => 'https://example.com'],
                'buttons' => [$button],
                'quickReplies' => [$button],
            ],
            'groupKey' => 'group-1',
        ], $this->sentBody());
    }

    public function test_it_sends_with_a_template_and_parameters(): void
    {
        $this->fake([$this->accepted()]);

        Hackle::alimTalk()->send(
            (new AlimTalkMessage('other-profile'))->templateCode('T1')->to(self::TO)
                ->parameters(['이름' => '홍길동', '#{금액}' => 1000])
        );

        $this->assertSame('/v1/messages/kakao/alimtalk/template-send', $this->sent()->getUri()->getPath());
        $this->assertSame([
            'profileKey' => 'other-profile',
            'recipient' => self::TO,
            'templateCode' => 'T1',
            'parameters' => ['#{이름}' => '홍길동', '#{금액}' => '1000'],
        ], $this->sentBody());
    }

    public function test_it_reserves_both_kinds(): void
    {
        $message = fn () => (new AlimTalkMessage)->templateCode('T1')->to(self::TO)->setReserved('2026-12-31 14:20');

        $this->fake([$this->accepted('a', 201), $this->accepted('b', 201)]);

        $this->assertTrue(Hackle::alimTalk()->send($message()->content(self::CONTENT))->isReserved());
        $this->assertTrue(Hackle::alimTalk()->send($message())->isReserved());

        $this->assertSame('/v1/reservations/kakao/alimtalk', $this->sent(0)->getUri()->getPath());
        $this->assertSame('/v1/reservations/kakao/alimtalk/template', $this->sent(1)->getUri()->getPath());
        $this->assertSame('2026-12-31 14:20:00', $this->sentBody(1)['scheduledAt']);
    }

    public function test_it_sends_a_fallback_message(): void
    {
        $this->fake([$this->reply(201, ['fileKey' => 'key-1']), $this->accepted()]);

        Hackle::alimTalk()->send(
            (new AlimTalkMessage)->templateCode('T1')->to(self::TO)->content(self::CONTENT)->fallback(
                (new SmsMessage)->type('MMS')->subject('제목')->content('대체 본문')->file('a.jpg', __FILE__)
            )
        );

        $this->assertSame([
            'sender' => self::FROM,
            'messageType' => 'MMS',
            'content' => ['message' => '대체 본문', 'title' => '제목', 'attachFileKeys' => ['key-1']],
        ], $this->sentBody(1)['fallback']);
    }

    public function test_it_rejects_incomplete_messages_without_sending(): void
    {
        $this->fake([]);

        $base = fn () => (new AlimTalkMessage)->templateCode('T1')->to(self::TO);
        $sms = fn () => (new SmsMessage)->content('대체');
        $messages = [
            (new AlimTalkMessage)->to(self::TO),
            (new AlimTalkMessage)->templateCode('T1'),
            $base()->profileKey(''),
            $base()->content(''),
            $base()->content(self::CONTENT)->parameters(['이름' => '값']),
            $base()->addButton(['type' => 'WL', 'name' => '버튼']),
            $base()->fallback($sms()->content('')),
            $base()->fallback($sms()->type('LMS')),
            $base()->fallback($sms()->to(self::TO)),
            $base()->fallback($sms()->contentType('AD')),
            $base()->fallback($sms()->setReserved('2026-12-31 14:20')),
            $base()->fallback($sms()->deferAtNight()),
            $base()->fallback($sms()->groupKey('group-1')),
            $base()->fallback($sms()->idempotencyKey('order-1')),
        ];

        foreach ($messages as $index => $message) {
            $this->assertInstanceOf(
                InvalidMessageException::class,
                $this->catchException(fn () => Hackle::alimTalk()->send($message)),
                "메시지 {$index}"
            );
        }

        $this->assertSame([], $this->history);
    }

    public function test_an_invalid_key_is_rejected_before_uploading_the_fallback_file(): void
    {
        $this->fake([$this->reply(201, ['fileKey' => 'key-1']), $this->accepted()]);

        $this->assertInstanceOf(InvalidMessageException::class, $this->catchException(
            fn () => Hackle::alimTalk()->send(
                (new AlimTalkMessage)->templateCode('T1')->to(self::TO)->idempotencyKey('한글키')
                    ->fallback((new SmsMessage)->type('MMS')->content(self::CONTENT)->file('a.jpg', __FILE__))
            )
        ));
        $this->assertSame([], $this->history);
    }

    public function test_a_dumped_message_hides_its_contents(): void
    {
        $message = (new AlimTalkMessage)->templateCode('T1')->to(self::TO)->content(self::CONTENT)
            ->title(self::CONTENT)->parameters(['이름' => self::CONTENT])
            ->fallback((new SmsMessage)->type('LMS')->content(self::CONTENT));

        foreach ([print_r($message, true), $this->dumped($message)] as $dumped) {
            $this->assertHidden($dumped);
            $this->assertStringContainsString('T1', $dumped);
            $this->assertStringContainsString('LMS', $dumped);
        }
    }

    public function test_it_uploads_an_image(): void
    {
        $this->fake([$this->reply(201, [
            'templateImageUrl' => 'https://example.com/a.jpg',
            'templateImageName' => 'a.jpg',
        ])]);

        $image = Hackle::alimTalk()->uploadImage('a.jpg', 'bytes', 'alim_talk_item_highlight');

        $this->assertSame('https://example.com/a.jpg', $image->url);
        $this->assertSame('a.jpg', $image->name);
        $this->assertSame('/v1/messages/kakao/alimtalk/images', $this->sent()->getUri()->getPath());
        $this->assertSame('imageType=alim_talk_item_highlight', $this->sent()->getUri()->getQuery());
        $this->assertStringContainsString('name="imageFile"', (string) $this->sent()->getBody());
    }

    public function test_it_lists_sender_profiles(): void
    {
        $this->fake([$this->reply(200, [
            ['profileKey' => null, 'channelId' => 'channel', 'status' => 'ACTIVE', 'categoryCodes' => ['001']],
        ])]);

        $profiles = Hackle::alimTalk()->senderProfiles();

        $this->assertSame('/v1/messages/kakao/sender-profiles', $this->sent()->getUri()->getPath());
        $this->assertNull($profiles[0]->profileKey);
        $this->assertSame(['001'], $profiles[0]->categoryCodes);
    }

    public function test_it_lists_templates(): void
    {
        $this->fake([$this->reply(200, [
            'content' => [
                ['templateCode' => 'T1', 'reviewStatus' => 'APPROVED'],
                ['templateCode' => 'T2', 'reviewStatus' => 'REJECTED'],
            ],
            'page' => ['number' => 0, 'size' => 20, 'totalElements' => 2, 'totalPages' => 1, 'hasNext' => false],
        ])]);

        $list = Hackle::alimTalk()->templates([
            'reviewStatus' => ['APPROVED', 'REJECTED'],
            'searchText' => '주문 안내',
            'profileKey' => null,
            'page' => 0,
        ]);

        $this->assertSame('/v1/messages/kakao/alimtalk/templates', $this->sent()->getUri()->getPath());
        $this->assertSame(
            'reviewStatus=APPROVED&reviewStatus=REJECTED&searchText=' . rawurlencode('주문 안내') . '&page=0',
            $this->sent()->getUri()->getQuery()
        );
        $this->assertCount(2, $list);
        $this->assertSame(2, $list->total);
        $this->assertFalse($list->hasNext);
        $this->assertSame([true, false], array_map(fn ($template) => $template->isApproved(), iterator_to_array($list)));
    }

    public function test_it_reads_one_template(): void
    {
        $this->fake([
            $this->reply(200, [
                'template' => ['templateCode' => 'T/1', 'reviewStatus' => 'APPROVED'],
                'detail' => ['templateContent' => '#{이름}님'],
            ]),
            $this->reply(200, [['status' => 'REJECTED', 'comments' => [['content' => '반려 사유']]]]),
            $this->reply(200, ['categories' => [['name' => '회원', 'subCategories' => [['code' => '001001']]]]]),
        ]);

        $template = Hackle::alimTalk()->template('T/1');
        $this->assertTrue($template->isApproved());
        $this->assertSame('#{이름}님', $template->detail['templateContent']);
        $this->assertSame('/v1/messages/kakao/alimtalk/templates/T%2F1', $this->sent(0)->getUri()->getPath());
        $this->assertSame('profileKey=fake-profile', $this->sent(0)->getUri()->getQuery());

        $histories = Hackle::alimTalk()->reviewHistories('T1', 'other');
        $this->assertSame('반려 사유', $histories[0]->get('comments.0.content'));
        $this->assertSame(
            '/v1/messages/kakao/alimtalk/templates/T1/review-histories',
            $this->sent(1)->getUri()->getPath()
        );
        $this->assertSame('profileKey=other', $this->sent(1)->getUri()->getQuery());

        $categories = Hackle::alimTalk()->templateCategories();
        $this->assertSame('001001', $categories[0]->get('subCategories.0.code'));
        $this->assertSame('/v1/messages/kakao/alimtalk/template-categories', $this->sent(2)->getUri()->getPath());

        $this->catchException(fn () => Hackle::alimTalk()->template(''));
        $this->assertCount(3, $this->history);
    }
}
