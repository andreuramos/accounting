<?php

namespace Integration\Invoice;

use Test\Integration\EndpointTest;

class GetInvoicesEndpointTest extends EndpointTest
{
    private const OWN_TAX_NUMBER = 'LIST0OWNEMITTER';
    private const OWN_NEW_TAX_NUMBER = 'LIST0OWNCHANGED';
    private const OTHER_TAX_NUMBER = 'LIST0OTHEREMITR';
    private const CUSTOMER_TAX_NUMBER = 'LIST00CUSTOMER';
    private const SUPPLIER_TAX_NUMBER = 'LIST00SUPPLIER';
    private const TAX_NUMBERS = [
        self::OWN_TAX_NUMBER,
        self::OWN_NEW_TAX_NUMBER,
        self::OTHER_TAX_NUMBER,
        self::CUSTOMER_TAX_NUMBER,
        self::SUPPLIER_TAX_NUMBER,
    ];

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('invoice');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_authorized_returns_200(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");

        $response = $this->client->get('invoice', [
            'headers' => [
                'Authorization' => "Bearer " . $this->authToken,
            ]
        ]);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_authorized_with_filters_returns_200(): void
    {
        $this->markTestSkipped("Unimplemented");
    }

    public function test_lists_only_the_invoices_of_the_own_account(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice();
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $emitted = $this->emitInvoice();
        $this->receiveInvoice('LIST-SUPPLIER-1');

        $invoices = $this->listInvoices([]);

        $this->assertEqualsCanonicalizing(
            [[self::OWN_TAX_NUMBER, $emitted], [self::SUPPLIER_TAX_NUMBER, 'LIST-SUPPLIER-1']],
            array_map(fn (array $invoice) => [$invoice['emitter_tax_number'], $invoice['invoice_number']], $invoices),
        );
    }

    public function test_does_not_list_another_account_invoices_by_their_emitter(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice();
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->assertSame([], $this->listInvoices(['emitted_by' => self::OTHER_TAX_NUMBER]));
    }

    public function test_names_the_customer_of_emitted_invoices_and_the_supplier_of_received_ones(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $emitted = $this->emitInvoice();
        $this->receiveInvoice('LIST-SUPPLIER-1');

        $invoices = $this->listInvoices([]);

        $this->assertEqualsCanonicalizing(
            [[$emitted, "List customer"], ['LIST-SUPPLIER-1', "List supplier"]],
            array_map(fn (array $invoice) => [$invoice['invoice_number'], $invoice['counterparty_name']], $invoices),
        );
    }

    public function test_does_not_list_another_account_invoices_addressed_to_the_own_tax_number(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice(self::OWN_TAX_NUMBER);
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->assertSame([], $this->listInvoices([]));
    }

    public function test_filters_by_direction_also_after_the_own_tax_number_changes(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $emittedBefore = $this->emitInvoice();
        $this->receiveInvoice('LIST-SUPPLIER-3');
        $this->changeOwnTaxNumber(self::OWN_NEW_TAX_NUMBER);
        $emittedAfter = $this->emitInvoice();
        $this->receiveInvoice('LIST-SUPPLIER-4');

        $emitted = $this->listInvoices(['direction' => 'emitted']);
        $received = $this->listInvoices(['direction' => 'received']);

        $this->assertEqualsCanonicalizing([
            [self::OWN_TAX_NUMBER, $emittedBefore],
            [self::OWN_NEW_TAX_NUMBER, $emittedAfter],
        ], array_map(fn (array $invoice) => [$invoice['emitter_tax_number'], $invoice['invoice_number']], $emitted));
        $this->assertEqualsCanonicalizing(
            ['LIST-SUPPLIER-3', 'LIST-SUPPLIER-4'],
            array_column($received, 'invoice_number'),
        );
    }

    public function test_filters_by_payment(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $emitted = $this->emitInvoice();
        $this->receiveInvoice('LIST-SUPPLIER-2', '2026-12-01');

        $paid = $this->listInvoices(['paid' => 'true']);
        $unpaid = $this->listInvoices(['paid' => 'false']);

        $this->assertSame([['LIST-SUPPLIER-2', '2026-12-01']], $this->numbersAndPaidDates($paid));
        $this->assertSame([[$emitted, null]], $this->numbersAndPaidDates($unpaid));
    }

    public function test_rejects_a_paid_filter_that_is_not_true_or_false(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->client->get('invoice', [
            'query' => ['paid' => '1'],
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(400, $response->getStatusCode());
    }

    public function tearDown(): void
    {
        $taxIdentities = 'SELECT id FROM tax_identity WHERE tax_number IN ("' . implode('", "', self::TAX_NUMBERS) . '")';
        $invoices = "SELECT id FROM invoice WHERE emitter_id IN ($taxIdentities) OR receiver_id IN ($taxIdentities)";
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM invoice WHERE emitter_id IN ($taxIdentities) OR receiver_id IN ($taxIdentities)");
        $this->deleteUser($this->email);
        $this->deleteUser($this->otherEmail());
        $this->pdo->query("DELETE FROM tax_identity WHERE id IN (SELECT id FROM ($taxIdentities) AS listed)");
        parent::tearDown();
    }

    private function otherEmail(): string
    {
        return 'other-' . $this->email;
    }

    private function loginWithBusiness(string $email, string $taxNumber): void
    {
        $this->registerUser($email, "");
        $this->login($email, "");
        $response = $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "list emitter $taxNumber",
                'tax_number' => $taxNumber,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertLessThan(300, $response->getStatusCode(), (string) $response->getBody());
    }

    private function changeOwnTaxNumber(string $taxNumber): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT account.business_id FROM account JOIN user ON user.id = account.main_user_id WHERE user.email = ?'
        );
        $stmt->execute([$this->email]);
        $response = $this->client->patch('business/' . $stmt->fetchColumn(), [
            'body' => json_encode(['tax_number' => $taxNumber], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
    }

    private function emitInvoice(string $customerTaxNumber = self::CUSTOMER_TAX_NUMBER): string
    {
        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "List customer",
                'customer_tax_name' => "List customer SL",
                'customer_tax_number' => $customerTaxNumber,
                'customer_tax_address' => "C Major 1",
                'customer_tax_zip_code' => "07001",
                'date' => '2026-11-30',
                'lines' => [['amount' => 1250, 'concept' => 'Capsa', 'quantity' => 2, 'vat_percent' => 21]],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function numbersAndPaidDates(array $invoices): array
    {
        return array_map(fn (array $invoice) => [$invoice['invoice_number'], $invoice['paid_on']], $invoices);
    }

    private function receiveInvoice(string $number, ?string $paidOn = null): void
    {
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode(array_filter([
                'paid_on' => $paidOn,
                'provider_name' => "List supplier",
                'provider_tax_name' => "List supplier SL",
                'provider_tax_number' => self::SUPPLIER_TAX_NUMBER,
                'provider_tax_address' => 'Camp Llarg 20',
                'provider_tax_zip_code' => '07130',
                'invoice_number' => $number,
                'date' => '2026-11-29',
                'lines' => [
                    ['concept' => "Malt", 'quantity' => 1, 'amount' => 10000, 'vat_percent' => 21],
                ],
                'category' => 'production',
                'concept' => 'Malt for batch 12',
            ]), JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
    }

    private function listInvoices(array $query): array
    {
        $response = $this->client->get('invoice', [
            'query' => $query,
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }
}
