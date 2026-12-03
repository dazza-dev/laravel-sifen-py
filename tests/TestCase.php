<?php

namespace DazzaDev\LaravelSifenPy\Tests;

use DazzaDev\LaravelSifenPy\LaravelSifenPyServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base test case that boots the package with the migrations applied on SQLite in memory.
 */
abstract class TestCase extends Orchestra
{
    /**
     * Packages providers.
     */
    protected function getPackageProviders($app): array
    {
        return [LaravelSifenPyServiceProvider::class];
    }

    /**
     * Run the package migrations.
     */
    protected function defineDatabaseMigrations(): void
    {
        (require __DIR__.'/../database/migrations/create_sifen_configs_table.php')->up();
        (require __DIR__.'/../database/migrations/create_sifen_documents_table.php')->up();

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }
}
