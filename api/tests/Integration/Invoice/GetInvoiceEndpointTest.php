<?php

namespace Integration\Invoice;

use Test\Integration\EndpointTest;

class GetInvoiceEndpointTest extends EndpointTest
{
    private const CUSTOMER_TAX_NUMBER = 'DETAIL0CUSTOMER';
    private const EMITTER_TAX_NUMBER = 'DETAIL00EMITTER';

    private string $invoiceNumber = '';

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('invoice/1');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_unknown_invoice_returns_404(): void
    {
        $this->loginWithBusiness();

        $response = $this->getInvoice('does-not-exist');

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_returns_invoice_with_lines_in_order(): void
    {
        $this->loginWithBusiness();
        $this->invoiceNumber = $this->emitInvoice();

        $response = $this->getInvoice($this->invoiceNumber);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $invoice = json_decode((string) $response->getBody(), true);
        $this->assertSame($this->invoiceNumber, $invoice['invoice_number']);
        $this->assertSame('Detail customer', $invoice['counterparty_name']);
        $customer = json_decode((string) $this->client->get('business', [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ])->getBody(), true)[0];
        $this->assertSame('Detail customer', $customer['name']);
        $this->assertSame($customer['id'], $invoice['counterparty_id']);
        $this->assertSame(130, $invoice['equivalence_surcharge_amount_cents']);
        $this->assertSame(6380, $invoice['total_amount_cents']);
        $this->assertSame(['Capsa', 'Exempt course'], array_column($invoice['lines'], 'concept'));
        $this->assertEquals([
            'concept' => 'Capsa',
            'quantity' => 2,
            'unit_price_cents' => 1250,
            'vat_percent' => 21,
            'base_amount_cents' => 2500,
            'vat_amount_cents' => 525,
            'equivalence_surcharge_percent' => 5.2,
            'equivalence_surcharge_amount_cents' => 130,
            'total_amount_cents' => 3155,
        ], $invoice['lines'][0]);
    }

    public function tearDown(): void
    {
        if ($this->invoiceNumber) {
            $this->pdo->query('DELETE FROM invoice_line WHERE invoice_id IN (SELECT id FROM invoice WHERE number="' . $this->invoiceNumber . '")');
            $this->pdo->query('DELETE FROM transaction WHERE invoice_id IN (SELECT id FROM invoice WHERE number="' . $this->invoiceNumber . '")');
            $this->pdo->query('DELETE FROM invoice WHERE number = "' . $this->invoiceNumber . '"');
        }
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM tax_identity WHERE tax_number IN ("' . self::CUSTOMER_TAX_NUMBER . '", "' . self::EMITTER_TAX_NUMBER . '")');
        parent::tearDown();
    }

    private function loginWithBusiness(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "detail emitter",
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
                'customer_name' => "Detail customer",
                'customer_tax_name' => "Detail customer SL",
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
                'customer_tax_address' => "C Major 1",
                'customer_tax_zip_code' => "07001",
                'date' => '2026-11-30',
                'lines' => [
                    [
                        'amount' => 1250,
                        'concept' => 'Capsa',
                        'quantity' => 2,
                        'vat_percent' => 21,
                        'equivalence_surcharge_percent' => 5.2,
                    ],
                    ['amount' => 3225, 'concept' => 'Exempt course', 'quantity' => 1, 'vat_percent' => 0],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function getInvoice(string $invoiceNumber)
    {
        return $this->client->get('invoice/' . rawurlencode($invoiceNumber), [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }
}
