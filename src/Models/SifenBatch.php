<?php

namespace DazzaDev\LaravelSifenPy\Models;

use DazzaDev\LaravelSifenPy\Jobs\CheckBatchJob;
use DazzaDev\SifenPy\Results\BatchResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SifenBatch extends Model
{
    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const NOT_FOUND = 'not_found';

    public const UNANSWERED = 'unanswered';

    protected $casts = [
        'checked_at' => 'datetime',
    ];

    protected $fillable = [
        'document_type',
        'batch_number',
        'status',
        'code',
        'message',
        'checks',
        'checked_at',
        'batchable_id',
        'batchable_type',
    ];

    /**
     * Store a sent batch with its documents, owned by the issuer when given, and schedule its first result check when SIFEN received it.
     */
    public static function fromResult(string $documentType, BatchResult $result, ?Model $owner = null): self
    {
        $received = $result->response->isReceived();

        $batch = new self([
            'document_type' => $documentType,
            'batch_number' => $result->response->batchNumber,
            'status' => $received ? self::RECEIVED : self::REJECTED,
            'code' => $result->response->code,
            'message' => $result->response->message,
        ]);
        $batch->batchable()->associate($owner);
        $batch->save();

        foreach ($result->documents as $document) {
            SifenDocument::fromResult($documentType, $document, $batch, $owner)
                ->update($received ? [] : ['status' => SifenDocument::REJECTED]);
        }

        if ($received) {
            CheckBatchJob::dispatch($batch->id)->delay(now()->addSeconds((int) config('laravel-sifen-py.batch_check.delay')));
        }

        return $batch;
    }

    /**
     * Documents sent in the batch.
     *
     * @return HasMany<SifenDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(SifenDocument::class);
    }

    /**
     * Issuer that sent the batch.
     *
     * @return MorphTo<Model, $this>
     */
    public function batchable(): MorphTo
    {
        return $this->morphTo();
    }
}
