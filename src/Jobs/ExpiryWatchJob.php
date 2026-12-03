<?php

namespace DazzaDev\LaravelSifenPy\Jobs;

use DazzaDev\LaravelSifenPy\Models\SifenCertificate;
use DazzaDev\LaravelSifenPy\Models\SifenDocument;
use DazzaDev\LaravelSifenPy\Notifications\ExpiryWarnings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Mail the certificates about to expire, the signed documents not sent yet and the rejected numbers not reused.
 */
class ExpiryWatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $emails = array_filter(array_map('trim', explode(',', (string) config('laravel-sifen-py.expiry_watch.mail'))));
        $warnings = $this->warnings();

        if ($emails === [] || $warnings === []) {
            return;
        }

        Notification::route('mail', $emails)->notify(new ExpiryWarnings($warnings));
    }

    /**
     * Warning lines of every issuer.
     *
     * @return string[]
     */
    public function warnings(): array
    {
        return [...$this->expiringCertificates(), ...$this->unsentDocuments(), ...$this->rejectedNumbers()];
    }

    /**
     * Latest certificate of each issuer that expires within the configured days.
     *
     * @return string[]
     */
    private function expiringCertificates(): array
    {
        $limit = now()->addDays((int) config('laravel-sifen-py.expiry_watch.certificate_days'))->endOfDay();

        return SifenCertificate::query()
            ->with('certificable')
            ->orderBy('id')
            ->get()
            ->keyBy(fn (SifenCertificate $certificate) => $certificate->certificable_type.'#'.$certificate->certificable_id)
            ->filter(fn (SifenCertificate $certificate) => $certificate->expiration_date?->lte($limit))
            ->map(fn (SifenCertificate $certificate) => __('laravel-sifen-py::notifications.certificate', [
                'owner' => self::owner($certificate->certificable),
                'date' => $certificate->expiration_date->format('Y-m-d'),
            ]))
            ->values()
            ->all();
    }

    /**
     * Signed documents never sent after the configured hours; SIFEN accepts them up to 72 hours after signing.
     *
     * @return string[]
     */
    private function unsentDocuments(): array
    {
        return SifenDocument::query()
            ->with('documentable')
            ->where('status', SifenDocument::GENERATED)
            ->where('created_at', '<=', now()->subHours((int) config('laravel-sifen-py.expiry_watch.unsent_hours')))
            ->get()
            ->map(fn (SifenDocument $document) => __('laravel-sifen-py::notifications.unsent', [
                'owner' => self::owner($document->documentable),
                'number' => $document->number,
                'cdc' => $document->cdc,
                'date' => $document->created_at?->format('Y-m-d H:i'),
            ]))
            ->all();
    }

    /**
     * Recently rejected numbers without a later document of the same type and number.
     *
     * @return string[]
     */
    private function rejectedNumbers(): array
    {
        return SifenDocument::query()
            ->with('documentable')
            ->where('status', SifenDocument::REJECTED)
            ->where('created_at', '>=', now()->subDays((int) config('laravel-sifen-py.expiry_watch.rejected_days')))
            ->get()
            ->unique(fn (SifenDocument $document) => $document->documentable_type.'#'.$document->documentable_id.'#'.$document->document_type.'#'.$document->number)
            ->reject(fn (SifenDocument $document) => SifenDocument::query()
                ->where('document_type', $document->document_type)
                ->where('number', $document->number)
                ->where('documentable_type', $document->documentable_type)
                ->where('documentable_id', $document->documentable_id)
                ->where('status', '!=', SifenDocument::REJECTED)
                ->exists())
            ->map(fn (SifenDocument $document) => __('laravel-sifen-py::notifications.rejected', [
                'owner' => self::owner($document->documentable),
                'number' => $document->number,
                'type' => $document->document_type,
            ]))
            ->values()
            ->all();
    }

    /**
     * Name of the issuer, or its class and key when it has no name.
     */
    private static function owner(?Model $owner): string
    {
        if ($owner === null) {
            return '-';
        }

        return (string) ($owner->getAttribute('name') ?? class_basename($owner).' #'.$owner->getKey());
    }
}
