<?php

namespace Daworks\HackleMessage;

use Daworks\HackleMessage\AlimTalk\AlimTalk;
use Daworks\HackleMessage\Sms\Sms;
use Daworks\HackleMessage\Webhook\WebhookController;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\ServiceProvider;

class HackleMessageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/hackle-message.php', 'hackle-message');
        $this->mergeWebhookConfig();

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

    /** mergeConfigFrom() 은 첫 단계만 합치므로, 앱이 webhook 의 일부만 지정하면 나머지 기본값이 사라진다. */
    private function mergeWebhookConfig(): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app['config'];
        $defaults = (require __DIR__ . '/../config/hackle-message.php')['webhook'];

        $config->set('hackle-message.webhook', (array) $config->get('hackle-message.webhook') + $defaults);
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
