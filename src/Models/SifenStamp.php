<?php

namespace DazzaDev\LaravelSifenPy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class SifenStamp extends Model
{
    use SoftDeletes;

    protected $casts = [
        'start_date' => 'date',
        'next_number' => 'integer',
    ];

    protected $fillable = [
        'number',
        'start_date',
        'establishment',
        'emission_point',
        'document_type',
        'next_number',
        'stampable_id',
        'stampable_type',
    ];

    /**
     * Reserve the next document number of the stamp, safe against concurrent requests.
     */
    public function takeNumber(): int
    {
        return DB::transaction(function (): int {
            $stamp = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $number = $stamp->next_number;

            $stamp->increment('next_number');
            $this->next_number = $number + 1;

            return $number;
        });
    }

    /**
     * Stamp data in the shape the document generator expects.
     *
     * @return array{number: string, start_date: string, establishment: string, emission_point: string}
     */
    public function toDocumentData(): array
    {
        return [
            'number' => $this->number,
            'start_date' => $this->start_date->format('Y-m-d'),
            'establishment' => $this->establishment,
            'emission_point' => $this->emission_point,
        ];
    }

    /**
     * Model that owns the stamp (company, branch...).
     *
     * @return MorphTo<Model, $this>
     */
    public function stampable(): MorphTo
    {
        return $this->morphTo();
    }
}
