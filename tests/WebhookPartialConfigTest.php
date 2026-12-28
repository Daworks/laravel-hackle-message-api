<?php

namespace Daworks\HackleMessage\Tests;

use Illuminate\Support\Facades\Route;

/** 0.1.0 에서 배포한 설정 파일에 webhook 항목을 일부만 추가한 경우. */
class WebhookPartialConfigTest extends TestCase
{
    // defineEnvironment() 는 서비스 프로바이더가 등록된 뒤에 실행되므로, 실제 앱처럼 설정 파일을 읽는 시점에 넣는다.
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('hackle-message', [
            'api_key' => self::API_KEY,
            'webhook' => ['enabled' => true, 'secret' => 'fake-secret', 'verify_ip' => true],
        ]);
    }

    public function test_missing_webhook_settings_use_the_defaults(): void
    {
        $this->assertTrue(Route::has('hackle-message.webhook'));
        $this->assertSame('hackle/webhook', config('hackle-message.webhook.path'));
        $this->assertCount(6, config('hackle-message.webhook.allowed_ips'));
        $this->assertSame('fake-secret', config('hackle-message.webhook.secret'));

        foreach (['3.37.108.4' => 200, '203.0.113.1' => 403] as $ip => $status) {
            $this->call('POST', '/hackle/webhook', [], [], [], [
                'HTTP_AUTHORIZATION' => 'fake-secret',
                'REMOTE_ADDR' => $ip,
            ], '{"messageKey":"msg_1"}')->assertStatus($status);
        }
    }
}
