<?php

namespace DazzaDev\LaravelSifenPy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SifenCertificate extends Model
{
    use SoftDeletes;

    protected $casts = [
        'password' => 'encrypted',
        'expiration_date' => 'date',
    ];

    protected $hidden = [
        'password',
    ];

    protected $fillable = [
        'path',
        'password',
        'expiration_date',
        'certificable_id',
        'certificable_type',
    ];

    /**
     * Model that owns the certificate.
     *
     * @return MorphTo<Model, $this>
     */
    public function certificable(): MorphTo
    {
        return $this->morphTo();
    }
}
