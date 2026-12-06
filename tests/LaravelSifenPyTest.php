<?php

namespace DazzaDev\LaravelSifenPy\Tests;

use DazzaDev\LaravelSifenPy\Facades\LaravelSifenPy;
use DazzaDev\LaravelSifenPy\Jobs\CheckBatchJob;
use DazzaDev\LaravelSifenPy\Jobs\ExpiryWatchJob;
use DazzaDev\LaravelSifenPy\Models\SifenBatch;
use DazzaDev\LaravelSifenPy\Models\SifenCsc;
use DazzaDev\LaravelSifenPy\Models\SifenDocument;
use DazzaDev\LaravelSifenPy\Models\SifenListing;
use DazzaDev\LaravelSifenPy\Models\SifenStamp;
use DazzaDev\LaravelSifenPy\Notifications\ExpiryWarnings;
use DazzaDev\LaravelSifenPy\Rules\ExistsInListings;
use DazzaDev\SifenPy\Exceptions\ClientException;
use DazzaDev\SifenPy\Results\BatchResult;
use DazzaDev\SifenPy\Results\DocumentResult;
use DazzaDev\SifenSender\Responses\BatchResponse;
use DazzaDev\SifenSender\Transport\Transport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;

class LaravelSifenPyTest extends TestCase
{
    private const CDC = '01800695631001001000000122026120211234567893';

    private const CDC_2 = '01800695631001001000000222026120211234567898';

    /**
     * SOAP envelope around a SIFEN response body
     */
    private static function soap(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope"><env:Header/><env:Body>'
            .$body
            .'</env:Body></env:Envelope>';
    }

    /**
     * Batch result query response with the given code and processed documents
     */
    private static function batchResult(string $code, string $results = ''): string
    {
        return self::soap(
            '<rResEnviConsLoteDe xmlns="http://ekuatia.set.gov.py/sifen/xsd"><dFecProc>2026-12-02T10:05:00-03:00</dFecProc>'
            ."<dCodResLot>{$code}</dCodResLot><dMsgResLot>Mensaje {$code}</dMsgResLot>{$results}</rResEnviConsLoteDe>"
        );
    }

    /**
     * Batch of two documents answered with the given reception code
     */
    private static function sentBatch(string $code): BatchResult
    {
        return new BatchResult(
            new BatchResponse('2026-12-02T10:00:00-03:00', $code, 'Lote recibido', '987654321', '10', ''),
            [
                new DocumentResult(self::CDC, '001-001-0000001', '<rDE/>', 'https://ekuatia.set.gov.py/consultas-test/qr?Id='.self::CDC),
                new DocumentResult(self::CDC_2, '001-001-0000002', '<rDE/>', 'https://ekuatia.set.gov.py/consultas-test/qr?Id='.self::CDC_2),
            ],
        );
    }

    public function test_install_command_loads_catalogs_once(): void
    {
        $this->artisan('sifen-py:install')->assertSuccessful();
        $this->artisan('sifen-py:install')->assertSuccessful();

        $this->assertSame(7, SifenListing::query()->where('type', 'tipos-documento')->count());
        $this->assertSame('Factura electrónica', SifenListing::query()->where('type', 'tipos-documento')->where('code', '1')->value('name'));
        $this->assertArrayHasKey('department', SifenListing::query()->where('type', 'ciudades')->firstOrFail()->data);
        $this->assertNull(SifenListing::query()->where('type', 'monedas')->firstOrFail()->data);
    }

    public function test_exists_in_listings_rule(): void
    {
        $this->artisan('sifen-py:install');
        $rules = ['type' => [new ExistsInListings('tipos-documento')]];

        $this->assertTrue(Validator::make(['type' => 1], $rules)->passes());

        $validator = Validator::make(['type' => 99], $rules);
        $this->assertTrue($validator->fails());
        $this->assertStringContainsString('tipos-documento', $validator->errors()->first('type'));
    }

    public function test_facade_returns_the_configured_client(): void
    {
        $this->assertSame(LaravelSifenPy::getClient(), LaravelSifenPy::getClient());
        $this->assertContains('tipos-documento', LaravelSifenPy::getListings());
    }

    public function test_received_batch_is_stored_and_checked_until_done(): void
    {
        Queue::fake();

        $batch = SifenBatch::fromResult('invoice', self::sentBatch('0300'));

        $this->assertSame(SifenBatch::RECEIVED, $batch->status);
        $this->assertSame([SifenDocument::SENT, SifenDocument::SENT], $batch->documents()->pluck('status')->all());
        Queue::assertPushed(CheckBatchJob::class, fn (CheckBatchJob $job) => $job->batchId === $batch->id && $job->delay !== null);

        $transport = new FakeTransport([
            self::batchResult('0361'),
            self::batchResult('0362',
                '<gResProcLote><id>'.self::CDC.'</id><dEstRes>Aprobado</dEstRes><dProtAut>111</dProtAut></gResProcLote>'
                .'<gResProcLote><id>'.self::CDC_2.'</id><dEstRes>Rechazado</dEstRes>'
                .'<gResProc><dCodRes>1000</dCodRes><dMsgRes>Error</dMsgRes></gResProc></gResProcLote>'
            ),
        ]);
        LaravelSifenPy::getClient()->setTransport($transport);

        (new CheckBatchJob($batch->id))->handle();
        $this->assertSame(SifenBatch::PROCESSING, $batch->refresh()->status);
        Queue::assertPushed(CheckBatchJob::class, 2);

        (new CheckBatchJob($batch->id))->handle();
        $batch->refresh();

        $this->assertSame(SifenBatch::DONE, $batch->status);
        $this->assertSame(2, $batch->checks);
        $this->assertStringContainsString('987654321', $transport->requests[0]);

        $approved = SifenDocument::query()->where('cdc', self::CDC)->firstOrFail();
        $this->assertSame(SifenDocument::APPROVED, $approved->status);
        $this->assertSame('111', $approved->authorization_number);

        $rejected = SifenDocument::query()->where('cdc', self::CDC_2)->firstOrFail();
        $this->assertSame(SifenDocument::REJECTED, $rejected->status);
        $this->assertSame([['code' => '1000', 'message' => 'Error']], $rejected->messages);
        Queue::assertPushed(CheckBatchJob::class, 2);
    }

    public function test_batch_check_stops_after_the_configured_attempts(): void
    {
        Queue::fake();
        config(['laravel-sifen-py.batch_check.attempts' => 1]);

        $batch = SifenBatch::fromResult('invoice', self::sentBatch('0300'));
        LaravelSifenPy::getClient()->setTransport(new FakeTransport([self::batchResult('0361')]));

        (new CheckBatchJob($batch->id))->handle();

        $this->assertSame(SifenBatch::UNANSWERED, $batch->refresh()->status);
        Queue::assertPushed(CheckBatchJob::class, 1);
    }

    public function test_rejected_batch_is_not_checked(): void
    {
        Queue::fake();

        $batch = SifenBatch::fromResult('invoice', self::sentBatch('0301'));

        $this->assertSame(SifenBatch::REJECTED, $batch->status);
        $this->assertSame([SifenDocument::REJECTED, SifenDocument::REJECTED], $batch->documents()->pluck('status')->all());
        Queue::assertNothingPushed();
    }

    public function test_stamp_takes_consecutive_numbers(): void
    {
        $stamp = SifenStamp::query()->create([
            'number' => '12345678',
            'start_date' => '2026-01-01',
            'establishment' => '001',
            'emission_point' => '001',
            'document_type' => 'invoice',
        ]);

        $this->assertSame(1, $stamp->takeNumber());
        $this->assertSame(2, $stamp->takeNumber());
        $this->assertSame(3, $stamp->refresh()->next_number);
        $this->assertSame(
            ['number' => '12345678', 'start_date' => '2026-01-01', 'establishment' => '001', 'emission_point' => '001'],
            $stamp->toDocumentData()
        );
    }

    public function test_batch_owned_by_an_issuer_is_checked_with_its_own_client(): void
    {
        Queue::fake();
        $company = Company::query()->create(['name' => 'Empresa']);
        LaravelSifenPy::getClient()->setTransport(new FakeTransport([self::batchResult('0362')]));

        $batch = SifenBatch::fromResult('invoice', self::sentBatch('0300'), $company);

        $this->assertTrue($batch->batchable->is($company));
        $this->assertSame(2, $company->sifenDocuments()->count());
        $this->assertSame(1, $company->sifenBatches()->count());

        try {
            (new CheckBatchJob($batch->id))->handle();
            $this->fail('The issuer client has no certificate.');
        } catch (ClientException) {
            $this->assertSame(SifenBatch::RECEIVED, $batch->refresh()->status);
        }

        $transport = new FakeTransport([self::batchResult('0362')]);
        $this->app->instance(Transport::class, $transport);

        (new CheckBatchJob($batch->id))->handle();

        $this->assertSame(SifenBatch::DONE, $batch->refresh()->status);
        $this->assertCount(1, $transport->requests);
    }

    public function test_issuer_client_uses_its_csc_environment(): void
    {
        $company = Company::query()->create(['name' => 'Empresa']);
        $company->sifenCscs()->create(['csc_id' => '0001', 'code' => 'ABCD0000000000000000000000000000', 'test' => false]);
        $company->sifenStamps()->create([
            'number' => '12345678', 'start_date' => '2026-01-01', 'establishment' => '001',
            'emission_point' => '001', 'document_type' => 'invoice',
        ]);

        $this->assertNotSame(LaravelSifenPy::getClient(), $company->sifenClient());
        $this->assertFalse((new \ReflectionProperty($company->sifenClient(), 'environment'))->getValue($company->sifenClient())->isTest());
        $this->assertSame(1, $company->sifenStamps()->count());
    }

    public function test_expiry_watch_mails_the_pending_warnings(): void
    {
        Notification::fake();
        config(['laravel-sifen-py.expiry_watch.mail' => 'a@example.com, b@example.com']);

        $renewed = Company::query()->create(['name' => 'Renovada']);
        $renewed->sifenCertificates()->create(['path' => 'old.p12', 'password' => 'x', 'expiration_date' => now()->addDays(10)]);
        $renewed->sifenCertificates()->create(['path' => 'new.p12', 'password' => 'x', 'expiration_date' => now()->addYear()]);
        $expiring = Company::query()->create(['name' => 'Por vencer']);
        $expiring->sifenCertificates()->create(['path' => 'a.p12', 'password' => 'x', 'expiration_date' => now()->addDays(5)]);

        self::document(1, '001-001-0000001', SifenDocument::GENERATED, $expiring, now()->subHours(50));
        self::document(2, '001-001-0000002', SifenDocument::GENERATED, $expiring, now()->subHour());
        self::document(3, '001-001-0000003', SifenDocument::REJECTED, $expiring, now()->subDay());
        self::document(4, '001-001-0000004', SifenDocument::REJECTED, $expiring, now()->subDay());
        self::document(5, '001-001-0000004', SifenDocument::APPROVED, $expiring, now());
        self::document(6, '001-001-0000005', SifenDocument::REJECTED, null, now()->subDays(40));

        (new ExpiryWatchJob)->handle();

        Notification::assertSentOnDemand(ExpiryWarnings::class, function (ExpiryWarnings $notification, array $channels, AnonymousNotifiable $notifiable) {
            $this->assertSame(['a@example.com', 'b@example.com'], $notifiable->routes['mail']);
            $this->assertCount(3, $notification->warnings);
            $this->assertStringContainsString('Por vencer', $notification->warnings[0]);
            $this->assertStringContainsString('001-001-0000001', $notification->warnings[1]);
            $this->assertStringContainsString('001-001-0000003', $notification->warnings[2]);

            return true;
        });
    }

    public function test_expiry_watch_needs_a_mail_and_is_scheduled_when_set(): void
    {
        Notification::fake();
        Company::query()->create(['name' => 'Empresa'])->sifenCertificates()
            ->create(['path' => 'a.p12', 'password' => 'x', 'expiration_date' => now()->addDays(5)]);

        (new ExpiryWatchJob)->handle();
        Notification::assertNothingSent();

        config(['laravel-sifen-py.expiry_watch.mail' => 'a@example.com']);
        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(fn ($event) => $event->description === ExpiryWatchJob::class));
    }

    /**
     * Document of the given owner, status and creation time.
     */
    private static function document(int $id, string $number, string $status, ?Company $owner, \DateTimeInterface $createdAt): void
    {
        $document = new SifenDocument([
            'document_type' => 'invoice',
            'cdc' => str_pad((string) $id, 44, '0', STR_PAD_LEFT),
            'number' => $number,
            'status' => $status,
            'qr_url' => 'https://ekuatia.set.gov.py/consultas-test/qr',
        ]);
        $document->documentable()->associate($owner);
        $document->created_at = $createdAt;
        $document->save();
    }

    public function test_csc_code_is_stored_encrypted(): void
    {
        $csc = SifenCsc::query()->create(['csc_id' => '0001', 'code' => 'ABCD0000000000000000000000000000']);

        $this->assertSame('ABCD0000000000000000000000000000', $csc->refresh()->code);
        $this->assertNotSame('ABCD0000000000000000000000000000', DB::table('sifen_cscs')->value('code'));
        $this->assertArrayNotHasKey('code', $csc->toArray());
    }
}
