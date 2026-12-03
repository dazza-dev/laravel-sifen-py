<?php

namespace DazzaDev\LaravelSifenPy\Models;

use DazzaDev\SifenPy\Results\DocumentResult;
use DazzaDev\SifenSender\Responses\ProcessingResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SifenDocument extends Model
{
    use SoftDeletes;

    public const GENERATED = 'generated';

    public const SENT = 'sent';

    public const APPROVED = 'approved';

    public const APPROVED_WITH_OBSERVATIONS = 'approved_with_observations';

    public const REJECTED = 'rejected';

    protected $casts = [
        'messages' => 'array',
    ];

    protected $fillable = [
        'document_type',
        'cdc',
        'number',
        'status',
        'authorization_number',
        'messages',
        'qr_url',
        'xml_path',
        'sifen_batch_id',
        'documentable_id',
        'documentable_type',
    ];

    /**
     * Store a generated or sent document, linked to its batch and issuer when given.
     */
    public static function fromResult(string $documentType, DocumentResult $result, ?SifenBatch $batch = null, ?Model $owner = null): self
    {
        $document = new self([
            'document_type' => $documentType,
            'cdc' => $result->cdc,
            'number' => $result->number,
            'status' => $result->response ? self::statusOf($result->response) : ($batch ? self::SENT : self::GENERATED),
            'authorization_number' => $result->response?->authorizationNumber,
            'messages' => $result->response?->messages,
            'qr_url' => $result->qrUrl,
            'xml_path' => $result->path,
            'sifen_batch_id' => $batch?->id,
        ]);
        $document->documentable()->associate($owner);
        $document->save();

        return $document;
    }

    /**
     * Map a SIFEN processing result to a document status.
     */
    public static function statusOf(ProcessingResult $result): string
    {
        return match (true) {
            $result->isApprovedWithObservations() => self::APPROVED_WITH_OBSERVATIONS,
            $result->isApproved() => self::APPROVED,
            $result->isRejected() => self::REJECTED,
            default => self::SENT,
        };
    }

    /**
     * Batch the document was sent in.
     *
     * @return BelongsTo<SifenBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(SifenBatch::class, 'sifen_batch_id');
    }

    /**
     * Model that owns the document (invoice, order...).
     *
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }
}
