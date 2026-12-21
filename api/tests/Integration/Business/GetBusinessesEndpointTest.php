<?php

namespace Test\Integration\Business;

use Test\Integration\EndpointTest;

class GetBusinessesEndpointTest extends EndpointTest
{
    private const OWN_TAX_NUMBER = 'BUSI00OWNEMITR';
    private const OTHER_TAX_NUMBER = 'BUSI0OTHEREMIT';
    private const CUSTOMER_TAX_NUMBER = 'BUSI00CUSTOMER';
    private const SUPPLIER_TAX_NUMBER = 'BUSI00SUPPLIER';
    private const TAX_NUMBERS = [
        self::OWN_TAX_NUMBER,
        self::OTHER_TAX_NUMBER,
        self::CUSTOMER_TAX_NUMBER,
        self::SUPPLIER_TAX_NUMBER,
    ];

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->get('business');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_customers_and_suppliers_become_businesses_of_the_account(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->emitInvoice("Bar Moix", "C Major 1");
        $this->receiveInvoice('BUSI-1');

        $businesses = $this->listBusinesses();
        foreach ($businesses as $business) {
            $this->assertIsInt($business['id']);
        }
        $this->assertSame([
            [
                'name' => "Bar Moix",
                'tax_name' => "Moix SL",
                'tax_number' => self::CUSTOMER_TAX_NUMBER,
                'tax_address' => "C Major 1",
                'tax_zip_code' => "07001",
                'language' => null,
            ],
            [
                'name' => "Brewery",
                'tax_name' => "Brewery SL",
                'tax_number' => self::SUPPLIER_TAX_NUMBER,
                'tax_address' => "Camp Llarg 20",
                'tax_zip_code' => "07130",
                'language' => null,
            ],
        ], array_map(fn (array $business) => array_diff_key($business, ['id' => null]), $businesses));
    }

    public function test_invoicing_a_business_again_keeps_its_stored_data(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->emitInvoice("Bar Moix", "C Major 1");

        $second = $this->emitInvoice("Typed again", "Somewhere else 2");

        $this->assertSame([["Bar Moix", "C Major 1"]], array_map(
            fn (array $business) => [$business['name'], $business['tax_address']],
            $this->listBusinesses(),
        ));
        $this->assertSame("Bar Moix", $this->getInvoice($second)['counterparty_name']);
    }

    public function test_lists_only_the_businesses_of_the_own_account(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice("Other account's name", "Other st 9");
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->assertSame([], $this->listBusinesses());

        $this->emitInvoice("Bar Moix", "C Major 1");
        $this->assertSame(["Bar Moix"], array_column($this->listBusinesses(), 'name'));
    }

    public function test_each_account_invoices_with_tax_identities_of_its_own_businesses(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice("Bar Moix", "C Major 1");
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->emitInvoice("Bar Moix", "C Major 1");

        $stmt = $this->pdo->query(
            'SELECT business.account_id FROM invoice ' .
            'JOIN tax_identity ON tax_identity.id = invoice.receiver_id ' .
            'JOIN business ON business.id = tax_identity.business_id ' .
            'WHERE tax_identity.tax_number = "' . self::CUSTOMER_TAX_NUMBER . '"'
        );
        $accounts = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertCount(2, $accounts);
        $this->assertCount(2, array_unique($accounts));
    }

    public function test_the_own_tax_data_are_the_ones_set_even_if_another_account_has_that_tax_number(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->receiveInvoice('BUSI-2');
        $this->loginWithBusiness($this->email, self::SUPPLIER_TAX_NUMBER);

        $number = $this->emitInvoice("Bar Moix", "C Major 1");

        $this->assertSame(
            "businesses emitter " . self::SUPPLIER_TAX_NUMBER,
            $this->getInvoice($number)['emitter_tax_name'],
        );
        $this->assertSame(["Bar Moix"], array_column($this->listBusinesses(), 'name'));
    }

    public function tearDown(): void
    {
        $taxIdentities = 'SELECT id FROM tax_identity WHERE tax_number IN ("' . implode('", "', self::TAX_NUMBERS) . '")';
        $invoices = "SELECT id FROM invoice WHERE emitter_id IN ($taxIdentities) OR receiver_id IN ($taxIdentities)";
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query(
            "DELETE FROM invoice WHERE emitter_id IN ($taxIdentities) OR receiver_id IN ($taxIdentities)"
        );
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
                'tax_name' => "businesses emitter $taxNumber",
                'tax_number' => $taxNumber,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertLessThan(300, $response->getStatusCode(), (string) $response->getBody());
    }

    private function emitInvoice(string $customerName, string $customerAddress): string
    {
        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => $customerName,
                'customer_tax_name' => "Moix SL",
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
                'customer_tax_address' => $customerAddress,
                'customer_tax_zip_code' => "07001",
                'date' => '2026-11-30',
                'lines' => [['amount' => 1250, 'concept' => 'Capsa', 'quantity' => 2, 'vat_percent' => 21]],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function receiveInvoice(string $number): void
    {
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode([
                'provider_name' => "Brewery",
                'provider_tax_name' => "Brewery SL",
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
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
    }

    private function getInvoice(string $number): array
    {
        $response = $this->client->get("invoice/$number", [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    private function listBusinesses(): array
    {
        $response = $this->client->get('business', [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }
}
