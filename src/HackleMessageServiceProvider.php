<?php

namespace Daworks\HackleMessage;

use Daworks\HackleMessage\AlimTalk\AlimTalk;
use Daworks\HackleMessage\Sms\Sms;
use Daworks\HackleMessage\Webhook\WebhookController;
use Illuminate\Support\ServiceProvider;

class HackleMessageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/hackle-message.php', 'hackle-message');

        $this->app->singleton(HackleClient::class, function ($app) {
            return new HackleClient((array) $app['config']->get('hackle-message'));
        });

        $this->app->singleton(Sms::class);

        $this->app->singleton(AlimTalk::class, function ($app) {
            return new AlimTalk(
                $app->make(HackleClient::class),
                $app->make(Sms::class),
                $app['config']->get('hackle-message.profile_key')
            );
        });

        $this->app->singleton(HackleManager::class);
    }

    public function boot(): void
    {
        if (WebhookController::isOn($this->app['config']->get('hackle-message.webhook.enabled'))) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/webhook.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/hackle-message.php' => $this->app->configPath('hackle-message.php'),
            ], ['config', 'hackle-message-config']);
        }
    }
}
