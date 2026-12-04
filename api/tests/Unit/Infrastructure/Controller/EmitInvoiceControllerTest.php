<?php

namespace Test\Unit\Infrastructure\Controller;

use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvalidCredentialsException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Domain\ValueObject\InvoiceNumber;
use App\Infrastructure\Controller\EmitInvoiceController;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpFoundation\Request;

class EmitInvoiceControllerTest extends AuthorizedControllerTest
{
    use ProphecyTrait;

    private $useCase;

    public function setUp(): void
    {
        parent::setUp();
        $this->useCase = $this->prophesize(EmitInvoiceUseCase::class);
    }

    public function test_fails_if_unauthorized()
    {
        $request = new Request();
        $controller = $this->getController();

        $this->expectException(InvalidCredentialsException::class);

        $controller($request);
    }

    public function test_fails_if_missing_parameters()
    {
        $request = $this->buildAuthorizedRequest([
            "customer_name" => "Atomic Garden",
            "customer_tax_name" => "Atomic Garden SL",
            "customer_tax_number" => "43568953F",
            "customer_tax_address" => "Carrer fals 123",
            "customer_tax_zip_code" => "07014"
        ]);
        $controller = $this->getController();

        $this->expectException(MissingMandatoryParameterException::class);

        $controller($request);
    }

    public function test_fails_if_lines_is_empty()
    {
        $request = $this->buildAuthorizedRequest([
            "customer_name" => "Atomic Garden",
            "customer_tax_name" => "Atomic Garden SL",
            "customer_tax_number" => "43568953F",
            "customer_tax_address" => "Carrer fals 123",
            "customer_tax_zip_code" => "07014",
            "lines" => [],
        ]);
        $controller = $this->getController();

        $this->expectException(MissingMandatoryParameterException::class);

        $controller($request);
    }

    public function test_invalid_invoice_line_fails()
    {
        $request = $this->buildAuthorizedRequest([
            "customer_name" => "Atomic Garden",
            "customer_tax_name" => "Atomic Garden SL",
            "customer_tax_number" => "43568953F",
            "customer_tax_address" => "Carrer fals 123",
            "customer_tax_zip_code" => "07014",
            "date" => "2023-06-27",
            "lines" => [
                [
                    "amount" => 1000,
                    "concept" => "Capsa de 12 Moixes",
                ],
            ],
        ]);
        $controller = $this->getController();

        $this->expectException(MissingMandatoryParameterException::class);

        $controller($request);
    }

    public function test_calls_usecase_and_returns_result()
    {
        $request = $this->buildAuthorizedRequest([
            "customer_name" => "Atomic Garden",
            "customer_tax_name" => "Atomic Garden SL",
            "customer_tax_number" => "43568953F",
            "customer_tax_address" => "Carrer fals 123",
            "customer_tax_zip_code" => "07014",
            "date" => "2023-06-27",
            "lines" => [
                [
                    "amount" => 1000,
                    "concept" => "Capsa de 12 Moixes",
                    "quantity" => 1,
                    "vat_percent" => 21,
                ],
            ],
        ]);
        $invoiceNumber = new InvoiceNumber('2023000001');
        $this->useCase->__invoke(Argument::type(EmitInvoiceCommand::class))
            ->shouldBeCalled()
            ->willReturn($invoiceNumber);
        $controller = $this->getController();

        $response = $controller($request);

        $decodedResponse = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('invoice_number', $decodedResponse);
        $this->assertEquals('2023000001', $decodedResponse['invoice_number']);

    }

    public function test_non_numeric_equivalence_surcharge_is_a_bad_request()
    {
        $request = $this->buildAuthorizedRequest($this->requestWithLine([
            "amount" => 1000,
            "concept" => "Capsa de 12 Moixes",
            "quantity" => 1,
            "vat_percent" => 21,
            "equivalence_surcharge_percent" => "lots",
        ]));
        $this->useCase->__invoke(Argument::any())->shouldNotBeCalled();

        $response = $this->getController()($request);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertStringContainsString(
            'equivalence_surcharge_percent (in the line 0): must be a number',
            $response->getContent(),
        );
    }

    public function test_invalid_line_values_are_a_bad_request()
    {
        $request = $this->buildAuthorizedRequest($this->requestWithLine([
            "amount" => 1000,
            "concept" => "Capsa de 12 Moixes",
            "quantity" => 1,
            "vat_percent" => 10,
            "equivalence_surcharge_percent" => 5.2,
        ]));
        $this->useCase->__invoke(Argument::any())->willThrow(
            new InvalidArgumentException('equivalence surcharge', 'does not go with 10.00 % VAT')
        );

        $response = $this->getController()($request);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertStringContainsString('does not go with 10.00 % VAT', $response->getContent());
    }

    private function requestWithLine(array $line): array
    {
        return [
            "customer_name" => "Atomic Garden",
            "customer_tax_name" => "Atomic Garden SL",
            "customer_tax_number" => "43568953F",
            "customer_tax_address" => "Carrer fals 123",
            "customer_tax_zip_code" => "07014",
            "date" => "2023-06-27",
            "lines" => [$line],
        ];
    }

    private function getController(): EmitInvoiceController
    {
        return new EmitInvoiceController(
            $this->tokenDecoder->reveal(),
            $this->userRepository->reveal(),
            $this->useCase->reveal(),
        );
    }
}
