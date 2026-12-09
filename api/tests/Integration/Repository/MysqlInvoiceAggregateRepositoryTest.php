<?php

namespace Test\Integration\Repository;

use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Infrastructure\ContainerFactory;
use App\Infrastructure\Repository\MysqlInvoiceAggregateRepository;
use PHPUnit\Framework\TestCase;

class MysqlInvoiceAggregateRepositoryTest extends TestCase
{
    private const EMITTER_ID = 900001;
    private const OTHER_EMITTER_ID = 900002;
    private const OWN_TAX_NUMBER = 'REPO00OWNTEST';

    private \PDO $pdo;
    private MysqlInvoiceAggregateRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $container = ContainerFactory::create();
        $this->pdo = $container->get(\PDO::class);
        $this->repository = $container->get(MysqlInvoiceAggregateRepository::class);
    }

    protected function tearDown(): void
    {
        $this->deleteOwnBusinessFixture();
        $this->pdo->exec(
            'DELETE invoice_line FROM invoice_line JOIN invoice ON invoice.id = invoice_line.invoice_id '
            . 'WHERE invoice.emitter_id IN (' . self::EMITTER_ID . ', ' . self::OTHER_EMITTER_ID . ')'
        );
        $this->pdo->exec(
            'DELETE FROM invoice WHERE emitter_id IN (' . self::EMITTER_ID . ', ' . self::OTHER_EMITTER_ID . ')'
        );
        parent::tearDown();
    }

    public function test_refuses_a_number_the_emitter_already_used(): void
    {
        $this->repository->save($this->invoice(self::EMITTER_ID, '2026-00001'));

        try {
            $this->repository->save($this->invoice(self::EMITTER_ID, '2026-00001'));
            $this->fail('The second invoice was saved');
        } catch (InvoiceNumberAlreadyTakenException) {
        }

        $this->assertSame(1, $this->countInvoices(self::EMITTER_ID));
    }

    public function test_saves_the_same_number_for_another_emitter(): void
    {
        $this->repository->save($this->invoice(self::EMITTER_ID, '2026-00001'));
        $this->repository->save($this->invoice(self::OTHER_EMITTER_ID, '2026-00001'));

        $this->assertSame(1, $this->countInvoices(self::OTHER_EMITTER_ID));
    }

    public function test_the_last_emitted_invoice_of_an_account_counts_every_tax_identity_of_its_own_business(): void
    {
        [$accountId, $formerTaxIdentityId, $currentTaxIdentityId] = $this->ownBusinessWithTwoTaxIdentities();
        $this->repository->save($this->invoice($formerTaxIdentityId, '2026-00002'));
        $this->repository->save($this->invoice($currentTaxIdentityId, '2026-00001'));
        $this->repository->save($this->invoice(self::EMITTER_ID, '2026-00009', $currentTaxIdentityId));

        $last = $this->repository->findLastEmittedByAccount(new Id($accountId));

        $this->assertEquals(new InvoiceNumber('2026-00002'), $last->invoiceNumber);
    }

    /** @return array{int, int, int} account id, then its own business's former and current tax identity ids */
    private function ownBusinessWithTwoTaxIdentities(): array
    {
        $this->pdo->exec('INSERT INTO account (main_user_id) VALUES (NULL)');
        $accountId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO business (account_id, name) VALUES ($accountId, 'Own')");
        $businessId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("UPDATE account SET business_id = $businessId WHERE id = $accountId");
        $taxIdentityIds = [];
        foreach (['Old street 1', 'New street 2'] as $street) {
            $this->pdo->exec(
                'INSERT INTO tax_identity (business_id, name, tax_name, tax_number, tax_address, tax_zip_code) ' .
                "VALUES ($businessId, 'Own', 'Own SL', '" . self::OWN_TAX_NUMBER . "', '$street', '07001')"
            );
            $taxIdentityIds[] = (int) $this->pdo->lastInsertId();
        }

        return [$accountId, ...$taxIdentityIds];
    }

    private function deleteOwnBusinessFixture(): void
    {
        $ownTaxIdentities = 'SELECT id FROM tax_identity WHERE tax_number = "' . self::OWN_TAX_NUMBER . '"';
        $this->pdo->exec(
            'DELETE invoice_line FROM invoice_line JOIN invoice ON invoice.id = invoice_line.invoice_id ' .
            "WHERE invoice.emitter_id IN ($ownTaxIdentities) OR invoice.receiver_id IN ($ownTaxIdentities)"
        );
        $this->pdo->exec(
            "DELETE FROM invoice WHERE emitter_id IN ($ownTaxIdentities) OR receiver_id IN ($ownTaxIdentities)"
        );
        $this->pdo->exec(
            'DELETE account FROM account JOIN business ON business.id = account.business_id ' .
            "JOIN tax_identity ON tax_identity.business_id = business.id " .
            'WHERE tax_identity.tax_number = "' . self::OWN_TAX_NUMBER . '"'
        );
    }

    private function invoice(int $emitterId, string $number, int $receiverId = 900100): InvoiceAggregate
    {
        $emitter = new TaxIdentity(new Id($emitterId), 'Emitter', 'Emitter SL', 'B00000001', new Address('Street', '07001'));
        $receiver = new TaxIdentity(new Id($receiverId), 'Receiver', 'Receiver SL', 'B00000002', new Address('Street', '07001'));

        return new InvoiceAggregate(
            new Invoice(new Id(null), new InvoiceNumber($number), $emitter->id, $receiver->id, new \DateTime('2026-01-15')),
            [new InvoiceLine('Beer', 1, new Money(1000), new Percentage(21))],
            $emitter,
            $receiver,
        );
    }

    private function countInvoices(int $emitterId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM invoice WHERE emitter_id = :emitter_id');
        $stmt->execute(['emitter_id' => $emitterId]);

        return (int) $stmt->fetchColumn();
    }
}
