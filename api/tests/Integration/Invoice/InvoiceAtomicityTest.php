<?php

namespace Test\Integration\Invoice;

use App\Application\Service\EventPublisherInterface;
use App\Application\Service\Timestamper;
use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Application\UseCase\EmitInvoice\InvoiceNumberGenerator;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceCommand;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceUseCase;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceCommand;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceUseCase;
use App\Domain\Entities\User;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Infrastructure\ContainerFactory;
use App\Infrastructure\Service\RedisEventPublisher;
use App\Infrastructure\Service\RedisEventQueue;
use Predis\Client;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Integration\EndpointTest;

class InvoiceAtomicityTest extends EndpointTest
{
    use ProphecyTrait;

    private const OWN_TAX_NUMBER = 'ATOMIC00OWNTEST';
    private const OTHER_TAX_NUMBER = 'ATOMIC00OTHER';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerUser($this->email, '');
        $this->login($this->email, '');
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => 'Own SL',
                'tax_number' => self::OWN_TAX_NUMBER,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $stmt = $this->pdo->prepare('SELECT id, account_id FROM user WHERE email = :email');
        $stmt->execute(['email' => $this->email]);
        $row = $stmt->fetch();
        $this->user = new User(new Id($row['id']), new Email($this->email), '');
        $this->user->setAccountId(new Id($row['account_id']));
        $this->container->set(
            EventPublisherInterface::class,
            $this->prophesize(EventPublisherInterface::class)->reveal(),
        );
    }

    protected function tearDown(): void
    {
        $invoices = 'SELECT id FROM invoice WHERE emitter_id IN (' . $this->taxIdentities() . ')';
        $this->pdo->exec('DELETE FROM transaction WHERE account_id = ' . $this->user->accountId()->getInt());
        $this->pdo->exec("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->exec('DELETE FROM invoice WHERE emitter_id IN (' . $this->taxIdentities() . ')');
        $this->deleteUser($this->email);
        parent::tearDown();
    }

    public function test_emitting_saves_nothing_when_the_income_fails(): void
    {
        $this->givenTransactionsCannotBeSaved();

        $this->assertFailsSavingNothing(
            fn () => $this->container->get(EmitInvoiceUseCase::class)($this->emitCommand())
        );
    }

    public function test_receiving_saves_nothing_when_the_expense_fails(): void
    {
        $this->givenTransactionsCannotBeSaved();

        $this->assertFailsSavingNothing(
            fn () => $this->container->get(ReceiveInvoiceUseCase::class)(new ReceiveInvoiceCommand(
                $this->user,
                'Supplier',
                'Supplier SL',
                self::OTHER_TAX_NUMBER,
                'Street 1',
                '07001',
                'A-1',
                '2026-12-01',
                [['concept' => 'Malt', 'quantity' => 1, 'amount' => 1000, 'vat_percent' => 21]],
                ExpenseCategory::Production,
                'Malt',
            ))
        );
    }

    public function test_recording_sales_saves_nothing_when_income_fails(): void
    {
        $this->givenTransactionsCannotBeSaved();

        $this->assertFailsSavingNothing(
            fn () => $this->container->get(RecordSimplifiedInvoiceUseCase::class)(new RecordSimplifiedInvoiceCommand(
                $this->user->accountId(),
                new \DateTime('2026-12-01'),
                'Market',
                [['amount' => 1000, 'vat_percent' => 21]],
            ))
        );
    }

    public function test_a_number_taken_meanwhile_is_retried_with_the_next(): void
    {
        $emitMeanwhile = function (): void {
            $otherRequest = ContainerFactory::create();
            $otherRequest->set(
                EventPublisherInterface::class,
                $this->container->get(EventPublisherInterface::class),
            );
            $otherRequest->get(EmitInvoiceUseCase::class)($this->emitCommand('ATOMIC00MEANWHILE'));
        };
        $this->container->set(InvoiceNumberGenerator::class, new class (
            $this->container->get(InvoiceRepositoryInterface::class),
            $this->container->get(Timestamper::class),
            $emitMeanwhile,
        ) extends InvoiceNumberGenerator {
            private bool $isTaken = false;

            public function __construct(
                InvoiceRepositoryInterface $invoiceRepository,
                Timestamper $timestamper,
                private readonly \Closure $emitMeanwhile,
            ) {
                parent::__construct($invoiceRepository, $timestamper);
            }

            public function __invoke(Id $accountId): InvoiceNumber
            {
                $number = parent::__invoke($accountId);
                if (!$this->isTaken) {
                    $this->isTaken = true;
                    ($this->emitMeanwhile)();
                }

                return $number;
            }
        });

        $number = $this->container->get(EmitInvoiceUseCase::class)($this->emitCommand());

        $this->assertStringEndsWith('-00002', $number->number);
        $this->assertSame(2, $this->countRows('invoice WHERE emitter_id IN (' . $this->taxIdentities() . ')'));
        $this->assertSame(2, $this->countRows('transaction WHERE account_id = ' . $this->user->accountId()->getInt()));
    }

    public function test_emitting_succeeds_when_redis_is_unreachable(): void
    {
        $unreachableRedis = new Client(['host' => '127.0.0.1', 'port' => 1]);
        $this->container->set(EventPublisherInterface::class, new RedisEventPublisher(
            new RedisEventQueue($unreachableRedis),
            fn (string $line) => null,
        ));

        $number = $this->container->get(EmitInvoiceUseCase::class)($this->emitCommand());

        $this->assertStringEndsWith('-00001', $number->number);
        $this->assertSame(1, $this->countRows('invoice WHERE emitter_id IN (' . $this->taxIdentities() . ')'));
    }

    private function givenTransactionsCannotBeSaved(): void
    {
        $transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $transactionRepository->save(Argument::any())->willThrow(new \RuntimeException('no transaction today'));
        $this->container->set(TransactionRepositoryInterface::class, $transactionRepository->reveal());
    }

    private function assertFailsSavingNothing(callable $save): void
    {
        try {
            $save();
            $this->fail('The transaction was saved');
        } catch (\RuntimeException $exception) {
            $this->assertSame('no transaction today', $exception->getMessage());
        }

        $this->assertSame(0, $this->countRows('invoice WHERE emitter_id IN (' . $this->taxIdentities() . ')'));
        $this->assertSame(1, $this->countRows('business WHERE account_id = ' . $this->user->accountId()->getInt()));
    }

    private function emitCommand(string $customerTaxNumber = self::OTHER_TAX_NUMBER): EmitInvoiceCommand
    {
        return new EmitInvoiceCommand(
            $this->user,
            'Customer',
            'Customer SL',
            $customerTaxNumber,
            'Street 1',
            '07001',
            new \DateTime('2026-12-01'),
            [['concept' => 'Beer', 'quantity' => 1, 'amount' => 1000, 'vat_percent' => 21]],
        );
    }

    private function taxIdentities(): string
    {
        return 'SELECT tax_identity.id FROM tax_identity JOIN business ON business.id = tax_identity.business_id ' .
            'WHERE business.account_id = ' . $this->user->accountId()->getInt();
    }

    private function countRows(string $rows): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $rows")->fetchColumn();
    }
}
