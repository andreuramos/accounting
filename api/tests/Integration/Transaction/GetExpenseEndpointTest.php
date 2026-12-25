<?php

namespace Test\Integration\Transaction;

use Test\Integration\EndpointTest;

class GetExpenseEndpointTest extends EndpointTest
{
    private const DESCRIPTION = 'test_get_expense';
    private const INVOICE_NUMBER = 'GETEXPENSE-1';

    public function test_returns_an_expense_with_its_invoice(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "test getexpense",
                'tax_number' => "GETEXPENSE00TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $received = $this->client->post('invoice/receive', [
            'body' => json_encode([
                'provider_name' => "SULLERICA",
                'provider_tax_name' => "Sullerica SL",
                'provider_tax_number' => "B076546546",
                'provider_tax_address' => 'Camp Llarg 20',
                'provider_tax_zip_code' => '07130',
                'invoice_number' => self::INVOICE_NUMBER,
                'date' => '2026-12-02',
                'paid_on' => '2026-12-04',
                'lines' => [['concept' => "Malt", 'quantity' => 1, 'amount' => 5000, 'vat_percent' => 21]],
                'category' => 'production',
                'concept' => self::DESCRIPTION,
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertEquals(201, $received->getStatusCode(), (string) $received->getBody());
        $id = json_decode((string) $this->client->get('expense', ['headers' => $this->headers()])->getBody(), true)[0]['id'];

        $response = $this->client->get("expense/$id", ['headers' => $this->headers()]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $expense = json_decode((string) $response->getBody(), true);
        $this->assertSame($id, $expense['id']);
        $this->assertSame(5000, $expense['amount_cents']);
        $this->assertSame(self::DESCRIPTION, $expense['description']);
        $this->assertSame('2026-12-02', $expense['date']);
        $supplier = json_decode((string) $this->client->get('business', ['headers' => $this->headers()])->getBody(), true)[0];
        $this->assertSame("SULLERICA", $supplier['name']);
        $invoice = $expense['invoice'];
        $this->assertSame(self::INVOICE_NUMBER, $invoice['invoice_number']);
        $this->assertSame('2026-12-04', $invoice['paid_on']);
        $this->assertSame("SULLERICA", $invoice['counterparty_name']);
        $this->assertSame($supplier['id'], $invoice['counterparty_id']);
        $this->assertSame("Sullerica SL", $invoice['emitter_tax_name']);
        $this->assertSame(1050, $invoice['vat_amount_cents']);
        $this->assertSame(6050, $invoice['total_amount_cents']);
        $this->assertSame(["Malt"], array_column($invoice['lines'], 'concept'));
        $this->assertSame('production', $expense['category']);
        $this->assertTrue($expense['deductible']);
    }

    public function test_an_expense_without_invoice_has_none(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $id = $this->create('expense');

        $response = $this->client->get("expense/$id", ['headers' => $this->headers()]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $expense = json_decode((string) $response->getBody(), true);
        $this->assertNull($expense['invoice']);
        $this->assertSame([], $expense['attachments']);
    }

    public function test_an_income_is_not_found(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $id = $this->create('income');

        $response = $this->client->get("expense/$id", ['headers' => $this->headers()]);

        $this->assertEquals(404, $response->getStatusCode());
        $this->assertEquals(['error' => "Expense $id not found"], json_decode((string) $response->getBody(), true));
    }

    public function test_the_expense_of_another_account_is_not_found(): void
    {
        $this->registerUser($this->otherEmail(), "pass");
        $this->login($this->otherEmail(), "pass");
        $id = $this->create('expense');
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");

        $response = $this->client->get("expense/$id", ['headers' => $this->headers()]);

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('expense/1');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $invoices = 'SELECT id FROM invoice WHERE number = "' . self::INVOICE_NUMBER . '"';
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query('DELETE FROM invoice WHERE number = "' . self::INVOICE_NUMBER . '"');
        $this->pdo->query('DELETE FROM transaction WHERE description = "' . self::DESCRIPTION . '"');
        $this->deleteUser($this->email);
        $this->deleteUser($this->otherEmail());
    }

    private function create(string $direction): int
    {
        $response = $this->client->post($direction, [
            'body' => json_encode([
                'amount' => 1250,
                'description' => self::DESCRIPTION,
                'date' => '2026-12-01',
                'category' => 'fixed',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['id'];
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->authToken];
    }

    private function otherEmail(): string
    {
        return 'other-' . $this->email;
    }
}
