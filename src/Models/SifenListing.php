<?php

namespace DazzaDev\LaravelSifenPy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SifenListing extends Model
{
    use SoftDeletes;

    protected $casts = [
        'data' => 'array',
    ];

    protected $fillable = [
        'name',
        'code',
        'data',
        'type',
    ];
}
