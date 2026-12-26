<?php

namespace Test\Integration\Invoice;

use Test\Integration\EndpointTest;

class SimplifiedInvoiceEndpointTest extends EndpointTest
{
    private const OWN_TAX_NUMBER = 'SIMPLE0OWN';
    private const OTHER_TAX_NUMBER = 'SIMPLE0OTHER';
    private const CUSTOMER_TAX_NUMBER = 'SIMPLE0CUSTOMER';
    private const TAX_NUMBERS = [self::OWN_TAX_NUMBER, self::OTHER_TAX_NUMBER, self::CUSTOMER_TAX_NUMBER];

    public function test_records_a_day_of_sales_as_an_income_of_its_base_with_the_invoice_behind(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $incomeId = $this->recordSimplifiedInvoice();
        $income = $this->getIncome($incomeId);

        $this->assertSame('Christmas market', $income['description']);
        $this->assertSame('2026-12-20', $income['date']);
        $this->assertSame(595_04, $income['amount_cents']);
        $invoice = $income['invoice'];
        $this->assertSame('simplified', $invoice['kind']);
        $this->assertNull($invoice['invoice_number']);
        $this->assertNull($invoice['receiver_tax_name']);
        $this->assertNull($invoice['counterparty_id']);
        $this->assertSame(self::OWN_TAX_NUMBER, $invoice['emitter_tax_number']);
        $this->assertSame('2026-12-20', $invoice['paid_on']);
        $this->assertSame(
            [['Drinks', 1, 413_22, 21, 86_78], ['Christmas market', 1, 181_82, 10, 18_18]],
            array_map(fn (array $line) => [
                $line['concept'],
                $line['quantity'],
                $line['base_amount_cents'],
                (int) $line['vat_percent'],
                $line['vat_amount_cents'],
            ], $invoice['lines']),
        );
        $this->assertSame(700_00, $invoice['total_amount_cents']);
    }

    public function test_is_listed_with_the_invoices_by_its_kind_and_its_income(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $incomeId = $this->recordSimplifiedInvoice();
        $number = $this->emitInvoice();

        $invoices = array_column($this->listInvoices([]), null, 'kind');

        $this->assertCount(2, $invoices);
        $this->assertSame($number, $invoices['full']['invoice_number']);
        $simplified = $invoices['simplified'];
        $this->assertNull($simplified['invoice_number']);
        $this->assertSame($incomeId, $simplified['transaction_id']);
        $this->assertSame('Christmas market', $simplified['concept']);
        $this->assertNull($simplified['counterparty_name']);
        $this->assertSame(700_00, $simplified['total_amount_cents']);
    }

    public function test_takes_no_number_from_the_series(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->recordSimplifiedInvoice();

        $this->assertSame(date('Y') . '-00001', $this->emitInvoice());
    }

    public function test_is_paid_and_emitted(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->recordSimplifiedInvoice();

        $this->assertCount(1, $this->listInvoices(['paid' => 'true', 'direction' => 'emitted']));
        $this->assertCount(0, $this->listInvoices(['paid' => 'false']));
        $this->assertCount(0, $this->listInvoices(['direction' => 'received']));
    }

    public function test_is_in_the_incomes_with_its_invoice_totals(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $incomeId = $this->recordSimplifiedInvoice();

        $response = $this->client->get('income', ['headers' => $this->headers()]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $incomes = json_decode((string) $response->getBody(), true);

        $this->assertSame([$incomeId], array_column($incomes, 'id'));
        $this->assertSame(
            ['invoice_number' => null, 'counterparty_name' => null, 'paid_on' => '2026-12-20',
                'vat_amount_cents' => 104_96, 'total_amount_cents' => 700_00],
            $incomes[0]['invoice'],
        );
    }

    public function test_a_line_without_its_base_is_refused(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->postSimplifiedInvoice(['lines' => [['vat_percent' => 21]]]);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertCount(0, $this->listInvoices([]));
    }

    public function test_an_expense_is_not_an_income(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $response = $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 1250, 'description' => 'Rent', 'date' => '2026-12-01', 'category' => 'fixed',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $expenseId = json_decode((string) $response->getBody(), true)['id'];

        $response = $this->client->get("income/$expenseId", ['headers' => $this->headers()]);

        $this->assertEquals(404, $response->getStatusCode());
        $this->assertSame(['error' => "Income $expenseId not found"], json_decode((string) $response->getBody(), true));
    }

    public function test_the_income_of_another_account_is_not_found(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $incomeId = $this->recordSimplifiedInvoice();
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->client->get("income/$incomeId", ['headers' => $this->headers()]);

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('income/1');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function tearDown(): void
    {
        $taxIdentities = 'SELECT id FROM tax_identity WHERE tax_number IN ("' . implode('", "', self::TAX_NUMBERS) . '")';
        $invoices = "SELECT id FROM invoice WHERE emitter_id IN ($taxIdentities)";
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM invoice WHERE emitter_id IN ($taxIdentities)");
        $accounts = 'SELECT account.id FROM account JOIN user ON user.id = account.main_user_id ' .
            'WHERE user.email IN ("' . $this->email . '", "' . $this->otherEmail() . '")';
        $this->pdo->query("DELETE FROM transaction WHERE account_id IN ($accounts)");
        $this->deleteUser($this->email);
        $this->deleteUser($this->otherEmail());
        $this->pdo->query("DELETE FROM tax_identity WHERE id IN (SELECT id FROM ($taxIdentities) AS listed)");
        parent::tearDown();
    }

    private function recordSimplifiedInvoice(): int
    {
        $response = $this->postSimplifiedInvoice();
        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['income_id'];
    }

    private function postSimplifiedInvoice(array $overrides = []): \Psr\Http\Message\ResponseInterface
    {
        return $this->client->post('invoice', [
            'body' => json_encode($overrides + [
                'kind' => 'simplified',
                'date' => '2026-12-20',
                'concept' => 'Christmas market',
                'lines' => [
                    ['amount' => 413_22, 'vat_percent' => 21, 'concept' => 'Drinks'],
                    ['amount' => 181_82, 'vat_percent' => 10],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
    }

    private function emitInvoice(): string
    {
        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => 'Simple customer',
                'customer_tax_name' => 'Simple customer SL',
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
                'customer_tax_address' => 'C Major 1',
                'customer_tax_zip_code' => '07001',
                'date' => '2026-12-21',
                'lines' => [['amount' => 1250, 'concept' => 'Capsa', 'quantity' => 2, 'vat_percent' => 21]],
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function getIncome(int $id): array
    {
        $response = $this->client->get("income/$id", ['headers' => $this->headers()]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    private function listInvoices(array $query): array
    {
        $response = $this->client->get('invoice', ['query' => $query, 'headers' => $this->headers()]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    private function loginWithBusiness(string $email, string $taxNumber): void
    {
        $this->registerUser($email, '');
        $this->login($email, '');
        $response = $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "simple $taxNumber",
                'tax_number' => $taxNumber,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertLessThan(300, $response->getStatusCode(), (string) $response->getBody());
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
