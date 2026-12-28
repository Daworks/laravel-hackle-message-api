<?php

namespace Daworks\HackleMessage\Tests;

use Illuminate\Support\Facades\Route;

class WebhookDisabledTest extends TestCase
{
    public function test_no_route_is_registered_by_default(): void
    {
        $this->assertFalse(config('hackle-message.webhook.enabled'));
        $this->assertFalse(Route::has('hackle-message.webhook'));
        $this->post('/hackle/webhook')->assertNotFound();
    }
}
