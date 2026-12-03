<?php

namespace DazzaDev\LaravelSifenPy\Facades;

use DazzaDev\SifenPy\Client;
use DazzaDev\SifenPy\Listing;
use Illuminate\Support\Facades\Facade;

class LaravelSifenPy extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'laravel-sifen-py';
    }

    /**
     * Get the client instance.
     */
    public static function getClient(): Client
    {
        return app('laravel-sifen-py');
    }

    /**
     * Get the available catalog names.
     *
     * @return string[]
     */
    public static function getListings(): array
    {
        return Listing::catalogs();
    }

    /**
     * Get the items of a catalog.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getListing(string $type): array
    {
        return Listing::get($type);
    }
}
