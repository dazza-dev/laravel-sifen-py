<?php

namespace DazzaDev\LaravelSifenPy;

use DazzaDev\LaravelSifenPy\Commands\SifenPyInstallCommand;
use DazzaDev\LaravelSifenPy\Jobs\ExpiryWatchJob;
use DazzaDev\SifenPy\Client;
use DazzaDev\SifenSender\Transport\Transport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class LaravelSifenPyServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-sifen-py.php', 'laravel-sifen-py');

        $this->app->singleton('laravel-sifen-py', function () {
            $client = new Client((bool) config('laravel-sifen-py.test'));

            if (config('laravel-sifen-py.certificate.path') && config('laravel-sifen-py.certificate.password')) {
                $client->setCertificate([
                    'path' => config('laravel-sifen-py.certificate.path'),
                    'password' => config('laravel-sifen-py.certificate.password'),
                ]);
            }

            if (config('laravel-sifen-py.csc.id') && config('laravel-sifen-py.csc.code')) {
                $client->setCsc((string) config('laravel-sifen-py.csc.id'), (string) config('laravel-sifen-py.csc.code'));
            }

            if (config('laravel-sifen-py.path')) {
                $client->setFilePath(config('laravel-sifen-py.path'));
            }

            if ($this->app->bound(Transport::class)) {
                $client->setTransport($this->app->make(Transport::class));
            }

            return $client;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/laravel-sifen-py.php' => config_path('laravel-sifen-py.php'),
        ], 'laravel-sifen-py-config');

        $this->publishes([
            $this->getMigrationFilePath('create_sifen_configs_table.php') => database_path('migrations/'.$this->getMigrationFileName('create_sifen_configs_table.php')),
            $this->getMigrationFilePath('create_sifen_documents_table.php') => database_path('migrations/'.$this->getMigrationFileName('create_sifen_documents_table.php')),
        ], 'laravel-sifen-py-migrations');

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'laravel-sifen-py');

        $this->commands([
            SifenPyInstallCommand::class,
        ]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('laravel-sifen-py.expiry_watch.mail')) {
                $schedule->job(new ExpiryWatchJob)->dailyAt((string) config('laravel-sifen-py.expiry_watch.at'));
            }
        });
    }

    /**
     * Get the migration file path.
     */
    protected function getMigrationFilePath(string $migrationFileName): string
    {
        return __DIR__.'/../database/migrations/'.$migrationFileName;
    }

    /**
     * Get the migration file name with current timestamp.
     */
    protected function getMigrationFileName(string $migrationFileName): string
    {
        return date('Y_m_d_His').'_'.$migrationFileName;
    }
}
