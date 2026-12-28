<?php

use Daworks\HackleMessage\Webhook\WebhookController;
use Illuminate\Support\Facades\Route;

// 웹훅을 켰을 때만 서비스 프로바이더가 이 파일을 읽는다.
Route::post(config('hackle-message.webhook.path') ?: 'hackle/webhook', WebhookController::class)
    ->middleware((array) config('hackle-message.webhook.middleware'))
    ->name('hackle-message.webhook');
