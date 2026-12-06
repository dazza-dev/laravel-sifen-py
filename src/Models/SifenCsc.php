<?php

namespace DazzaDev\LaravelSifenPy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SifenCsc extends Model
{
    use SoftDeletes;

    protected $casts = [
        'code' => 'encrypted',
        'test' => 'boolean',
    ];

    protected $hidden = [
        'code',
    ];

    protected $fillable = [
        'csc_id',
        'code',
        'test',
        'cscable_id',
        'cscable_type',
    ];

    /**
     * Model that owns the CSC.
     *
     * @return MorphTo<Model, $this>
     */
    public function cscable(): MorphTo
    {
        return $this->morphTo();
    }
}
