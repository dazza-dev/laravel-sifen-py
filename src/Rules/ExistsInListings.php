<?php

namespace DazzaDev\LaravelSifenPy\Rules;

use Closure;
use DazzaDev\LaravelSifenPy\Models\SifenListing;
use Illuminate\Contracts\Validation\ValidationRule;

class ExistsInListings implements ValidationRule
{
    public function __construct(private string $type) {}

    /**
     * Validate that the value is a code of the given catalog.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! SifenListing::query()->where('type', $this->type)->where('code', (string) $value)->exists()) {
            $fail('laravel-sifen-py::validation.exists_in_listings')->translate([
                'type' => $this->type,
            ]);
        }
    }
}
