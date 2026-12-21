<?php

namespace Test\Unit\Infrastructure\Controller;

use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceCommand;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvalidCredentialsException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Infrastructure\Controller\ReceiveInvoiceController;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpFoundation\Request;

class ReceiveInvoiceControllerTest extends AuthorizedControllerTest
{
    use ProphecyTrait;
    
    private const REQUEST = [
        'provider_name' => "BREWERY",
        'provider_tax_name' => "Brewery SL",
        'provider_tax_number' => "B076546546",
        'provider_tax_address' => 'Camp Llarg 20',
        'provider_tax_zip_code' => '07130',
        'invoice_number' => '20230000232',
        'date' => '2024-01-03',
        'lines' => [
            ['concept' => "Lot 3 cervesa moixa", 'quantity' => 1, 'amount' => 3000_00, 'vat_percent' => 21],
        ],
        'category' => 'production',
        'concept' => ' Lot 3 bottling ',
    ];

    private $useCase;
    
    public function setUp(): void
    {
        parent::setUp();
        $this->useCase = $this->prophesize(ReceiveInvoiceUseCase::class);
    }

    public function test_fails_if_unauthorized(): void
    {
        $request = new Request();
        $controller = $this->getController();

        $this->expectException(InvalidCredentialsException::class);

        $controller($request);
    }
    
    public function test_fails_if_missing_parameter(): void
    {
        $request = $this->buildAuthorizedRequest(array_diff_key(self::REQUEST, ['provider_tax_number' => null]));
        $controller = $this->getController();

        $this->expectException(MissingMandatoryParameterException::class);

        $controller($request);
    }

    public function test_fails_if_a_line_misses_its_vat_percent(): void
    {
        $request = $this->buildAuthorizedRequest(array_merge(self::REQUEST, [
            'lines' => [['concept' => "Malt", 'quantity' => 1, 'amount' => 100_00]],
        ]));
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $this->expectException(MissingMandatoryParameterException::class);

        $this->getController()($request);
    }

    public function test_rejects_lines_that_are_not_a_list(): void
    {
        $request = $this->buildAuthorizedRequest(array_merge(self::REQUEST, ['lines' => "Malt"]));
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($request);

        self::assertEquals(400, $response->getStatusCode());
        self::assertSame(['error' => 'lines: must be a list of lines'], json_decode($response->getContent(), true));
    }

    public function test_passes_the_lines_to_the_usecase_and_returns_201(): void
    {
        $request = $this->buildAuthorizedRequest(self::REQUEST);
        $this->useCase->__invoke(Argument::that(
            fn (ReceiveInvoiceCommand $command) => $command->lines === self::REQUEST['lines']
                && $command->category === ExpenseCategory::Production
                && $command->concept === 'Lot 3 bottling'
                && null === $command->deductibility
        ))->shouldBeCalled();

        $response = $this->getController()($request);

        self::assertEquals(201, $response->getStatusCode());
    }

    public function test_passes_the_paid_date_to_the_usecase(): void
    {
        $request = $this->buildAuthorizedRequest(self::REQUEST + ['paid_on' => '2024-01-10']);
        $this->useCase->__invoke(Argument::that(
            fn (ReceiveInvoiceCommand $command) => $command->paid_on == new \DateTime('2024-01-10')
        ))->shouldBeCalled();

        $response = $this->getController()($request);

        self::assertEquals(201, $response->getStatusCode());
    }

    public function test_passes_whether_it_is_deductible_to_the_usecase(): void
    {
        $request = $this->buildAuthorizedRequest(
            self::REQUEST + ['deductible' => false, 'non_deductible_reason' => 'Personal use']
        );
        $this->useCase->__invoke(Argument::that(
            fn (ReceiveInvoiceCommand $command) => $command->deductibility == new Deductibility(false, 'Personal use')
        ))->shouldBeCalled();

        $response = $this->getController()($request);

        self::assertEquals(201, $response->getStatusCode());
    }

    public function test_rejects_an_invalid_deductibility(): void
    {
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($this->buildAuthorizedRequest(self::REQUEST + ['deductible' => 'yes']));

        self::assertEquals(400, $response->getStatusCode());
        self::assertSame(['error' => 'deductible: must be true or false'], json_decode($response->getContent(), true));
    }

    /** @dataProvider invalidConcepts */
    public function test_rejects_a_missing_or_blank_concept(array $request): void
    {
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($this->buildAuthorizedRequest($request));

        self::assertEquals(400, $response->getStatusCode());
        self::assertSame(['error' => 'concept: must be a non-empty text'], json_decode($response->getContent(), true));
    }

    public static function invalidConcepts(): array
    {
        return [
            'missing' => [array_diff_key(self::REQUEST, ['concept' => null])],
            'blank' => [['concept' => '  '] + self::REQUEST],
        ];
    }

    /** @dataProvider invalidCategories */
    public function test_rejects_a_missing_or_unknown_category(array $request): void
    {
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($this->buildAuthorizedRequest($request));

        self::assertEquals(400, $response->getStatusCode());
        self::assertSame(
            ['error' => 'category: must be one of production, fixed, material, research_innovation'],
            json_decode($response->getContent(), true),
        );
    }

    public static function invalidCategories(): array
    {
        return [
            'missing' => [array_diff_key(self::REQUEST, ['category' => null])],
            'unknown' => [['category' => 'beer'] + self::REQUEST],
        ];
    }

    public function test_rejects_an_invalid_paid_date(): void
    {
        $request = $this->buildAuthorizedRequest(self::REQUEST + ['paid_on' => '10/01/2024']);
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($request);

        self::assertEquals(400, $response->getStatusCode());
        self::assertSame(
            ['error' => 'paid_on: must be a date as YYYY-MM-DD, or null'],
            json_decode($response->getContent(), true),
        );
    }

    public function test_answers_400_when_the_usecase_rejects_an_argument(): void
    {
        $request = $this->buildAuthorizedRequest(self::REQUEST + ['paid_on' => '2024-01-01']);
        $this->useCase->__invoke(Argument::any())
            ->willThrow(new InvalidArgumentException('paid_on', 'cannot be before the invoice date'));

        $response = $this->getController()($request);

        self::assertEquals(400, $response->getStatusCode());
    }

    private function getController(): ReceiveInvoiceController
    {
        return new ReceiveInvoiceController(
            $this->tokenDecoder->reveal(),
            $this->userRepository->reveal(),
            $this->useCase->reveal(),
        );
    }
}