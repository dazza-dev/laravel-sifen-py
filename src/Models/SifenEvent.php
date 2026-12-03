<?php

namespace DazzaDev\LaravelSifenPy\Models;

use DazzaDev\SifenPy\Results\EventResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SifenEvent extends Model
{
    use SoftDeletes;

    protected $casts = [
        'messages' => 'array',
    ];

    protected $fillable = [
        'event_type',
        'event_id',
        'cdc',
        'status',
        'messages',
        'xml_path',
        'eventable_id',
        'eventable_type',
    ];

    /**
     * Store a sent event with the result of its first processed item.
     */
    public static function fromResult(string $eventType, string $eventId, EventResult $result, ?string $cdc = null): self
    {
        $processed = $result->response->results[0] ?? null;

        return self::create([
            'event_type' => $eventType,
            'event_id' => $eventId,
            'cdc' => $cdc,
            'status' => $processed ? SifenDocument::statusOf($processed) : SifenDocument::SENT,
            'messages' => $processed?->messages,
            'xml_path' => $result->path,
        ]);
    }

    /**
     * Model that owns the event.
     *
     * @return MorphTo<Model, $this>
     */
    public function eventable(): MorphTo
    {
        return $this->morphTo();
    }
}
