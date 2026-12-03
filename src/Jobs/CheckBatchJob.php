<?php

namespace DazzaDev\LaravelSifenPy\Jobs;

use DazzaDev\LaravelSifenPy\Facades\LaravelSifenPy;
use DazzaDev\LaravelSifenPy\Models\SifenBatch;
use DazzaDev\LaravelSifenPy\Models\SifenDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Query a batch result in SIFEN with its issuer's client and update its documents, checking again later while it is still processing.
 */
class CheckBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $batchId) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $batch = SifenBatch::query()->find($this->batchId);

        if (! $batch || ! in_array($batch->status, [SifenBatch::RECEIVED, SifenBatch::PROCESSING], true)) {
            return;
        }

        $owner = $batch->batchable;
        $client = $owner && method_exists($owner, 'sifenClient') ? $owner->sifenClient() : LaravelSifenPy::getClient();
        $response = $client->searchBatch((string) $batch->batch_number);

        $batch->fill([
            'code' => $response->code,
            'message' => $response->message,
            'checks' => $batch->checks + 1,
            'checked_at' => now(),
        ]);

        if ($response->isDone()) {
            foreach ($response->results as $result) {
                $batch->documents()->where('cdc', $result->id)->update([
                    'status' => SifenDocument::statusOf($result),
                    'authorization_number' => $result->authorizationNumber,
                    'messages' => json_encode($result->messages),
                ]);
            }

            $batch->status = SifenBatch::DONE;
        } elseif ($response->isNotFound()) {
            $batch->status = SifenBatch::NOT_FOUND;
        } elseif ($batch->checks >= (int) config('laravel-sifen-py.batch_check.attempts')) {
            $batch->status = SifenBatch::UNANSWERED;
        } else {
            $batch->status = SifenBatch::PROCESSING;
            self::dispatch($batch->id)->delay(now()->addSeconds((int) config('laravel-sifen-py.batch_check.delay')));
        }

        $batch->save();
    }
}
