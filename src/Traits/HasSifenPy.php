<?php

namespace DazzaDev\LaravelSifenPy\Traits;

use DazzaDev\LaravelSifenPy\Models\SifenBatch;
use DazzaDev\LaravelSifenPy\Models\SifenCertificate;
use DazzaDev\LaravelSifenPy\Models\SifenCsc;
use DazzaDev\LaravelSifenPy\Models\SifenDocument;
use DazzaDev\LaravelSifenPy\Models\SifenEvent;
use DazzaDev\LaravelSifenPy\Models\SifenStamp;
use DazzaDev\SifenPy\Client;
use DazzaDev\SifenSender\Transport\Transport;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

/**
 * SIFEN data of an issuer (company, branch...) and a client configured with its own certificate and CSC.
 */
trait HasSifenPy
{
    /**
     * Certificates of the issuer.
     *
     * @return MorphMany<SifenCertificate, $this>
     */
    public function sifenCertificates(): MorphMany
    {
        return $this->morphMany(SifenCertificate::class, 'certificable');
    }

    /**
     * CSCs of the issuer.
     *
     * @return MorphMany<SifenCsc, $this>
     */
    public function sifenCscs(): MorphMany
    {
        return $this->morphMany(SifenCsc::class, 'cscable');
    }

    /**
     * Stamps of the issuer.
     *
     * @return MorphMany<SifenStamp, $this>
     */
    public function sifenStamps(): MorphMany
    {
        return $this->morphMany(SifenStamp::class, 'stampable');
    }

    /**
     * Documents of the issuer.
     *
     * @return MorphMany<SifenDocument, $this>
     */
    public function sifenDocuments(): MorphMany
    {
        return $this->morphMany(SifenDocument::class, 'documentable');
    }

    /**
     * Batches of the issuer.
     *
     * @return MorphMany<SifenBatch, $this>
     */
    public function sifenBatches(): MorphMany
    {
        return $this->morphMany(SifenBatch::class, 'batchable');
    }

    /**
     * Events of the issuer.
     *
     * @return MorphMany<SifenEvent, $this>
     */
    public function sifenEvents(): MorphMany
    {
        return $this->morphMany(SifenEvent::class, 'eventable');
    }

    /**
     * Build a client with the issuer's latest certificate and CSC; the CSC sets the environment and a Transport bound in the container replaces cURL.
     */
    public function sifenClient(): Client
    {
        $csc = $this->sifenCscs()->latest('id')->first();
        $client = new Client($csc ? $csc->test : (bool) config('laravel-sifen-py.test'));

        if ($certificate = $this->sifenCertificates()->latest('id')->first()) {
            $client->setCertificate([
                'path' => Storage::disk(config('laravel-sifen-py.certificate_disk'))->path($certificate->path),
                'password' => $certificate->password,
            ]);
        }

        if ($csc) {
            $client->setCsc($csc->csc_id, $csc->code);
        }

        if (config('laravel-sifen-py.path')) {
            $client->setFilePath(config('laravel-sifen-py.path'));
        }

        if (app()->bound(Transport::class)) {
            $client->setTransport(app(Transport::class));
        }

        return $client;
    }
}
