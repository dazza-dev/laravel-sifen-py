<?php

namespace DazzaDev\LaravelSifenPy\Tests;

use DazzaDev\LaravelSifenPy\Traits\HasSifenPy;
use Illuminate\Database\Eloquent\Model;

/**
 * Issuer model used by the tests.
 */
class Company extends Model
{
    use HasSifenPy;

    protected $fillable = ['name'];
}
