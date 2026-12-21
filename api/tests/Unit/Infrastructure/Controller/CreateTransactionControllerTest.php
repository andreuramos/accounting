<?php

namespace Test\Unit\Infrastructure\Controller;

use App\Application\UseCase\CreateTransaction\CreateTransactionCommand;
use App\Application\UseCase\CreateTransaction\CreateTransactionUseCase;
use App\Domain\Exception\InvalidCredentialsException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\Controller\CreateTransactionController;
use Prophecy\Argument;
use Symfony\Component\HttpFoundation\Request;

class CreateTransactionControllerTest extends AuthorizedControllerTest
{
    private $createTransactionUseCase;

    public function setUp(): void
    {
        parent::setUp();
        $this->createTransactionUseCase = $this->prophesize(CreateTransactionUseCase::class);
    }

    public function test_unauthorized_fails(): void
    {
        $this->expectException(InvalidCredentialsException::class);

        $this->buildController()(new Request());
    }

    /** @dataProvider incompleteBodies */
    public function test_missing_parameter_fails(array $body): void
    {
        $this->expectException(MissingMandatoryParameterException::class);

        $this->buildController()($this->buildTransactionRequest($body, TransactionDirection::Income));
    }

    public static function incompleteBodies(): array
    {
        return [
            'amount' => [['description' => 'Hops', 'date' => '2026-12-01']],
            'description' => [['amount' => 100, 'date' => '2026-12-01']],
            'date' => [['amount' => 100, 'description' => 'Hops']],
        ];
    }

    /** @dataProvider invalidBodies */
    public function test_invalid_parameter_answers_400(array $body, string $error): void
    {
        $this->createTransactionUseCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->buildController()($this->buildTransactionRequest($body, TransactionDirection::Expense));

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(['error' => $error], json_decode($response->getContent(), true));
    }

    public static function invalidBodies(): array
    {
        $valid = ['amount' => 1250, 'description' => 'Hops', 'date' => '2026-12-01', 'category' => 'production'];
        $category = 'category: must be one of production, fixed, material, research_innovation';
        $positive = 'amount: must be a whole number greater than 0';
        return [
            'zero amount' => [['amount' => 0] + $valid, $positive],
            'negative amount' => [['amount' => -100] + $valid, $positive],
            'amount in euros' => [['amount' => 12.5] + $valid, $positive],
            'amount as text' => [['amount' => '1250'] + $valid, $positive],
            'blank description' => [['description' => '  '] + $valid, 'description: must be a non-empty text'],
            'date as text' => [['date' => 'yesterday'] + $valid, 'date: must be a date as YYYY-MM-DD'],
            'impossible date' => [['date' => '2026-02-30'] + $valid, 'date: must be a date as YYYY-MM-DD'],
            'no category' => [array_diff_key($valid, ['category' => null]), $category],
            'unknown category' => [['category' => 'beer'] + $valid, $category],
            'deductible as text' => [['deductible' => 'no'] + $valid, 'deductible: must be true or false'],
        ];
    }

    public function test_trims_the_description(): void
    {
        $this->createTransactionUseCase->__invoke(Argument::that(
            fn (CreateTransactionCommand $command) => $command->description === 'Hops'
        ))
            ->shouldBeCalled()
            ->willReturn(new Id(23));

        $this->buildController()($this->buildTransactionRequest(
            ['amount' => 1250, 'description' => ' Hops ', 'date' => '2026-12-01', 'category' => 'fixed'],
            TransactionDirection::Expense,
        ));
    }

    /** @dataProvider directions */
    public function test_creates_a_transaction_of_the_route_direction(
        TransactionDirection $direction,
        ?ExpenseCategory $category,
        ?Deductibility $deductibility,
    ): void {
        $this->createTransactionUseCase->__invoke(Argument::that(
            fn (CreateTransactionCommand $command) => $command->direction === $direction
                && $command->accountId == new Id(2)
                && $command->amountCents === 1250
                && $command->description === 'Hops'
                && $command->date === '2026-12-01'
                && $command->category === $category
                && $command->deductibility == $deductibility
        ))
            ->shouldBeCalled()
            ->willReturn(new Id(23));

        $response = $this->buildController()($this->buildTransactionRequest(
            [
                'amount' => 1250,
                'description' => 'Hops',
                'date' => '2026-12-01',
                'category' => 'material',
                'deductible' => false,
                'non_deductible_reason' => 'No invoice',
            ],
            $direction,
        ));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(['id' => 23], json_decode($response->getContent(), true));
    }

    public static function directions(): array
    {
        return [
            'income, which has neither' => [TransactionDirection::Income, null, null],
            'expense' => [
                TransactionDirection::Expense,
                ExpenseCategory::Material,
                new Deductibility(false, 'No invoice'),
            ],
        ];
    }

    private function buildTransactionRequest(array $body, TransactionDirection $direction): Request
    {
        $request = $this->buildAuthorizedRequest($body);
        $request->attributes->set('direction', $direction->value);
        return $request;
    }

    private function buildController(): CreateTransactionController
    {
        return new CreateTransactionController(
            $this->tokenDecoder->reveal(),
            $this->userRepository->reveal(),
            $this->createTransactionUseCase->reveal(),
        );
    }
}
