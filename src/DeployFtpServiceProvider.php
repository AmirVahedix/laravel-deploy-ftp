<?php

namespace AmirVahedix\DeployFtp;

use AmirVahedix\DeployFtp\Commands\DeployFtpCommand;
use AmirVahedix\DeployFtp\Commands\DeployFtpEditCommand;
use Illuminate\Support\ServiceProvider;

class DeployFtpServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/deploy-ftp.php', 'deploy-ftp');
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                DeployFtpCommand::class,
                DeployFtpEditCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/deploy-ftp.php' => config_path('deploy-ftp.php'),
            ], 'deploy-ftp-config');
        }
    }
}
