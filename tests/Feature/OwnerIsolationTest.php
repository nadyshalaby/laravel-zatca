<?php

namespace Corecave\Zatca\Tests\Feature;

use Carbon\Carbon;
use Corecave\Zatca\Certificate\Certificate;
use Corecave\Zatca\Certificate\CertificateManager;
use Corecave\Zatca\Facades\Zatca;
use Corecave\Zatca\Hash\HashChainManager;
use Corecave\Zatca\Invoice\InvoiceBuilder;
use Corecave\Zatca\Models\ZatcaCertificate;
use Corecave\Zatca\Models\ZatcaInvoice;
use Corecave\Zatca\Tests\TestCase;
use Illuminate\Support\Str;

class OwnerIsolationTest extends TestCase
{
    private const FIRST_OWNER = 1;

    private const SECOND_OWNER = 2;

    public function test_each_owner_counts_its_invoices_from_one(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');
        $this->recordInvoice(self::FIRST_OWNER, 'INV-2', 'hash-a2');

        Zatca::forOwner(self::SECOND_OWNER);

        $this->assertSame(1, $this->chain()->getNextIcv());

        Zatca::forOwner(self::FIRST_OWNER);

        $this->assertSame(3, $this->chain()->getNextIcv());
    }

    public function test_an_owner_chains_to_its_own_previous_invoice(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');
        $this->recordInvoice(self::SECOND_OWNER, 'INV-1', 'hash-b1');
        $this->recordInvoice(self::SECOND_OWNER, 'INV-2', 'hash-b2');

        Zatca::forOwner(self::FIRST_OWNER);
        $this->assertSame('hash-a1', $this->chain()->getPreviousInvoiceHash());

        Zatca::forOwner(self::SECOND_OWNER);
        $this->assertSame('hash-b2', $this->chain()->getPreviousInvoiceHash());
    }

    public function test_an_owner_with_no_invoice_starts_from_the_initial_hash(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');

        Zatca::forOwner(self::SECOND_OWNER);

        $this->assertSame($this->chain()->getInitialHash(), $this->chain()->getPreviousInvoiceHash());
    }

    public function test_the_same_invoice_number_is_found_per_owner(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');
        $this->recordInvoice(self::SECOND_OWNER, 'INV-1', 'hash-b1');

        Zatca::forOwner(self::SECOND_OWNER);

        $this->assertSame('hash-b1', $this->chain()->getInvoiceByNumber('INV-1')->hash);
        $this->assertSame(1, $this->chain()->getStatistics()['total_invoices']);
    }

    public function test_an_application_that_names_no_owner_keeps_one_chain(): void
    {
        $this->recordInvoice(null, 'INV-1', 'hash-1');
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');

        Zatca::forOwner(null);

        $this->assertSame(2, $this->chain()->getNextIcv());
        $this->assertSame('hash-1', $this->chain()->getPreviousInvoiceHash());
        $this->assertNull(ZatcaInvoice::where('hash', 'hash-1')->value('owner_id'));
    }

    public function test_storing_a_certificate_leaves_the_other_owners_certificate_active(): void
    {
        $this->storeCertificate(self::FIRST_OWNER, 'secret-a');
        $this->storeCertificate(self::SECOND_OWNER, 'secret-b');
        $this->storeCertificate(self::SECOND_OWNER, 'secret-b-renewed');

        Zatca::forOwner(self::FIRST_OWNER);
        $this->assertSame('secret-a', $this->certificates()->getActive('production')->getSecret());

        Zatca::forOwner(self::SECOND_OWNER);
        $this->assertSame('secret-b-renewed', $this->certificates()->getActive('production')->getSecret());

        $this->assertSame(1, ZatcaCertificate::forOwner(self::SECOND_OWNER)->active()->count());
    }

    public function test_an_owner_without_a_certificate_has_none(): void
    {
        $this->storeCertificate(self::FIRST_OWNER, 'secret-a');

        Zatca::forOwner(self::SECOND_OWNER);

        $this->assertNull($this->certificates()->getActive('production'));
        $this->assertFalse($this->certificates()->hasActiveProductionCertificate());
    }

    public function test_revoking_one_owners_certificates_keeps_the_others(): void
    {
        $this->storeCertificate(self::FIRST_OWNER, 'secret-a');
        $this->storeCertificate(self::SECOND_OWNER, 'secret-b');

        Zatca::forOwner(self::FIRST_OWNER);
        $this->certificates()->deactivateAll('production');

        $this->assertNull($this->certificates()->getActive('production'));

        Zatca::forOwner(self::SECOND_OWNER);
        $this->assertNotNull($this->certificates()->getActive('production'));
    }

    public function test_cleanup_removes_only_the_named_owners_rows(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');
        $this->recordInvoice(self::SECOND_OWNER, 'INV-1', 'hash-b1');
        $this->storeCertificate(self::FIRST_OWNER, 'secret-a');
        $this->storeCertificate(self::SECOND_OWNER, 'secret-b');

        $removed = Zatca::forOwner(self::FIRST_OWNER)->cleanup(['invoices' => true, 'certificates' => true]);

        $this->assertSame(1, $removed['invoices']);
        $this->assertSame(1, $removed['production_certificates']);
        $this->assertSame(1, ZatcaInvoice::count());
        $this->assertSame(self::SECOND_OWNER, ZatcaInvoice::first()->owner_id);
        $this->assertSame(1, ZatcaCertificate::count());
    }

    public function test_running_as_another_owner_returns_to_the_previous_one(): void
    {
        Zatca::forOwner(self::FIRST_OWNER);

        $inside = Zatca::asOwner(self::SECOND_OWNER, fn () => Zatca::ownerId());

        $this->assertSame(self::SECOND_OWNER, $inside);
        $this->assertSame(self::FIRST_OWNER, Zatca::ownerId());
    }

    public function test_a_built_invoice_takes_the_current_owners_counter_and_hash(): void
    {
        $this->recordInvoice(self::FIRST_OWNER, 'INV-1', 'hash-a1');
        $this->recordInvoice(self::FIRST_OWNER, 'INV-2', 'hash-a2');

        Zatca::forOwner(self::SECOND_OWNER);

        $invoice = InvoiceBuilder::simplified()
            ->setInvoiceNumber('INV-1')
            ->setSeller(['name' => 'Second Co', 'vat_number' => '300000000000003'])
            ->addLineItem(['name' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'vat_rate' => 15])
            ->build();

        $this->assertSame(1, $invoice->getIcv());
        $this->assertSame($this->chain()->getInitialHash(), $invoice->getPreviousInvoiceHash());
    }

    private function chain(): HashChainManager
    {
        return $this->app->make(HashChainManager::class);
    }

    private function certificates(): CertificateManager
    {
        return $this->app->make(CertificateManager::class);
    }

    private function recordInvoice(?int $ownerId, string $number, string $hash): void
    {
        Zatca::asOwner($ownerId, fn () => $this->chain()->recordInvoice(
            uuid: (string) Str::uuid(),
            icv: $this->chain()->getNextIcv(),
            invoiceNumber: $number,
            hash: $hash,
            previousHash: $this->chain()->getPreviousInvoiceHash(),
            type: 'invoice',
            subType: 'standard',
            totalAmount: 100,
            vatAmount: 15,
        ));
    }

    private function storeCertificate(int $ownerId, string $secret): void
    {
        Zatca::asOwner($ownerId, fn () => $this->certificates()->store(new Certificate(
            type: 'production',
            certificate: 'not-a-real-certificate',
            privateKey: 'not-a-real-key',
            secret: $secret,
            expiresAt: Carbon::now()->addYear(),
        )));
    }
}
