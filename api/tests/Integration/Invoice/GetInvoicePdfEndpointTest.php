<?php

namespace Integration\Invoice;

use App\Application\UseCase\RenderInvoice\RenderInvoiceCommand;
use App\Application\UseCase\RenderInvoice\RenderInvoiceUseCase;
use App\Domain\Service\InvoicePdfFileName;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use Test\Integration\EndpointTest;

class GetInvoicePdfEndpointTest extends EndpointTest
{
    private const CUSTOMER_TAX_NUMBER = 'PDF0000CUSTOMER';
    private const EMITTER_TAX_NUMBER = 'PDF00000EMITTER';

    private string $invoiceNumber = '';

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('invoice/pdf?number=1');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_missing_number_fails(): void
    {
        $this->loginWithBusiness();

        $response = $this->getPdf('');

        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_unknown_invoice_returns_404(): void
    {
        $this->loginWithBusiness();

        $response = $this->getPdf('does-not-exist');

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_not_rendered_invoice_returns_409(): void
    {
        $this->loginWithBusiness();
        $this->invoiceNumber = $this->emitInvoice();

        $response = $this->getPdf($this->invoiceNumber);

        $this->assertEquals(409, $response->getStatusCode());
    }

    public function test_rendered_invoice_is_downloaded(): void
    {
        $this->loginWithBusiness();
        $this->invoiceNumber = $this->emitInvoice();
        $this->container->get(RenderInvoiceUseCase::class)(
            new RenderInvoiceCommand($this->accountId(), $this->invoiceNumber)
        );

        $response = $this->getPdf($this->invoiceNumber);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('application/pdf', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString(
            "invoice-{$this->invoiceNumber}.pdf",
            $response->getHeaderLine('Content-Disposition'),
        );
        $this->assertStringStartsWith('%PDF', (string) $response->getBody());
    }

    public function tearDown(): void
    {
        if ($this->invoiceNumber) {
            @unlink('tmp/' . InvoicePdfFileName::for(
                new Id($this->accountId()),
                new InvoiceNumber($this->invoiceNumber),
            ));
            $this->pdo->query('DELETE FROM invoice_line WHERE invoice_id IN (SELECT id FROM invoice WHERE number="' . $this->invoiceNumber . '")');
            $this->pdo->query('DELETE FROM income WHERE invoice_id IN (SELECT id FROM invoice WHERE number="' . $this->invoiceNumber . '")');
            $this->pdo->query('DELETE FROM invoice WHERE number = "' . $this->invoiceNumber . '"');
        }
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM business WHERE tax_id IN ("' . self::CUSTOMER_TAX_NUMBER . '", "' . self::EMITTER_TAX_NUMBER . '")');
        parent::tearDown();
    }

    private function loginWithBusiness(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "pdf emitter",
                'tax_number' => self::EMITTER_TAX_NUMBER,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function emitInvoice(): string
    {
        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "PDF customer",
                'customer_tax_name' => "PDF customer SL",
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
                'customer_tax_address' => "C Major 1",
                'customer_tax_zip_code' => "07001",
                'date' => '2026-11-30',
                'lines' => [
                    ['amount' => 1000, 'concept' => 'Capsa', 'quantity' => 2, 'vat_percent' => 21],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function getPdf(string $invoiceNumber)
    {
        return $this->client->get('invoice/pdf?number=' . urlencode($invoiceNumber), [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function accountId(): int
    {
        $stmt = $this->pdo->prepare('SELECT account_id FROM user WHERE email = :email');
        $stmt->execute([':email' => $this->email]);

        return (int) $stmt->fetchColumn();
    }
}
