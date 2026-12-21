<?php

namespace Test\Integration\Business;

use Psr\Http\Message\ResponseInterface;
use Test\Integration\EndpointTest;

class BusinessEndpointTest extends EndpointTest
{
    private const OWN_TAX_NUMBER = 'BUSD00OWNEMITR';
    private const OWN_NEW_TAX_NUMBER = 'BUSD0OWNCHANGD';
    private const OTHER_TAX_NUMBER = 'BUSD0OTHEREMIT';
    private const CUSTOMER_TAX_NUMBER = 'BUSD00CUSTOMER';
    private const CUSTOMER_NEW_TAX_NUMBER = 'BUSD0CUSTCHNGD';
    private const SUPPLIER_TAX_NUMBER = 'BUSD00SUPPLIER';
    private const TAX_NUMBERS = [
        self::OWN_TAX_NUMBER,
        self::OWN_NEW_TAX_NUMBER,
        self::OTHER_TAX_NUMBER,
        self::CUSTOMER_TAX_NUMBER,
        self::CUSTOMER_NEW_TAX_NUMBER,
        self::SUPPLIER_TAX_NUMBER,
    ];

    public function test_unauthorized_fails(): void
    {
        $this->assertEquals(401, $this->client->get('business/1')->getStatusCode());
        $this->assertEquals(401, $this->client->patch('business/1')->getStatusCode());
    }

    public function test_returns_a_business(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->emitInvoice();
        $id = $this->customerId();

        $this->assertSame([
            'id' => $id,
            'name' => "Bar Moix",
            'tax_name' => "Moix SL",
            'tax_number' => self::CUSTOMER_TAX_NUMBER,
            'tax_address' => "C Major 1",
            'tax_zip_code' => "07001",
            'language' => null,
        ], $this->getBusiness($id));
    }

    public function test_businesses_of_another_account_are_not_found(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $this->emitInvoice();
        $id = $this->customerId();
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->assertEquals(404, $this->request('GET', $id)->getStatusCode());
        $this->assertEquals(404, $this->request('PATCH', $id, ['name' => "Stolen"])->getStatusCode());

        $this->login($this->otherEmail(), "");
        $this->assertSame("Bar Moix", $this->getBusiness($id)['name']);
    }

    public function test_an_id_that_is_not_a_number_is_not_found(): void
    {
        $this->assertEquals(404, $this->client->get('business/moix')->getStatusCode());
    }

    public function test_renaming_shows_the_new_name_on_issued_invoices_and_adds_no_tax_identity(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();
        $id = $this->customerId();

        $updated = $this->patchBusiness($id, ['name' => "Can Moix"]);

        $this->assertSame("Can Moix", $updated['name']);
        $this->assertSame($updated, $this->getBusiness($id));
        $this->assertSame("Can Moix", $this->getInvoice($number)['counterparty_name']);
        $this->assertSame(1, $this->countTaxIdentities($id));
    }

    public function test_new_tax_data_are_used_by_new_invoices_and_not_by_issued_ones(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $issued = $this->emitInvoice();
        $issuedBefore = $this->getInvoice($issued);
        $id = $this->customerId();

        $updated = $this->patchBusiness($id, ['tax_name' => "Moix i Fills SL", 'tax_address' => "C Nou 2"]);
        $new = $this->emitInvoice();

        $this->assertSame([
            'id' => $id,
            'name' => "Bar Moix",
            'tax_name' => "Moix i Fills SL",
            'tax_number' => self::CUSTOMER_TAX_NUMBER,
            'tax_address' => "C Nou 2",
            'tax_zip_code' => "07001",
            'language' => null,
        ], $updated);
        $this->assertSame([$updated], $this->listBusinesses());
        $this->assertSame($issuedBefore, $this->getInvoice($issued));
        $this->assertSame("Moix i Fills SL", $this->getInvoice($new)['receiver_tax_name']);
        $this->assertSame(2, $this->countTaxIdentities($id));
    }

    public function test_the_language_is_set_kept_and_removed(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->emitInvoice();
        $id = $this->customerId();

        $this->patchBusiness($id, ['language' => 'ca']);
        $this->assertSame('ca', $this->getBusiness($id)['language']);

        $this->patchBusiness($id, ['name' => "Can Moix", 'tax_address' => "C Nou 2"]);
        $this->assertSame('ca', $this->getBusiness($id)['language']);

        $this->patchBusiness($id, ['language' => null]);
        $this->assertNull($this->getBusiness($id)['language']);
        $this->assertSame(2, $this->countTaxIdentities($id));
    }

    public function test_a_new_customer_gets_the_language_sent_with_its_first_invoice(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $this->emitInvoice(['customer_language' => 'en']);
        $this->assertSame('en', $this->getBusiness($this->customerId())['language']);

        $this->emitInvoice(['customer_language' => 'ca']);
        $this->assertSame('en', $this->getBusiness($this->customerId())['language']);
    }

    public function test_an_unknown_customer_language_emits_no_invoice(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->postInvoice(['customer_language' => 'fr']);

        $this->assertEquals(400, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame([], $this->listBusinesses());
    }

    public function test_changes_the_tax_number(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->emitInvoice();
        $id = $this->customerId();

        $this->patchBusiness($id, ['tax_number' => self::CUSTOMER_NEW_TAX_NUMBER]);

        $this->assertSame(self::CUSTOMER_NEW_TAX_NUMBER, $this->getBusiness($id)['tax_number']);
    }

    public function test_a_tax_number_of_another_business_of_the_account_conflicts(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $this->emitInvoice();
        $id = $this->customerId();
        $before = $this->getBusiness($id);
        $this->receiveInvoice('BUSD-1');

        $response = $this->request('PATCH', $id, ['name' => "Can Moix", 'tax_number' => self::SUPPLIER_TAX_NUMBER]);

        $this->assertEquals(409, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame($before, $this->getBusiness($id));
    }

    public function test_the_own_business_changes_its_tax_data_and_keeps_its_invoices_and_numbering(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $issued = $this->emitInvoice();
        $issuedBefore = $this->getInvoice($issued);

        $this->patchBusiness($this->ownBusinessId(), [
            'tax_name' => "Own SL",
            'tax_number' => self::OWN_NEW_TAX_NUMBER,
        ]);
        $new = $this->emitInvoice();

        $this->assertSame($issuedBefore, $this->getInvoice($issued));
        $this->assertSame("Own SL", $this->getInvoice($new)['emitter_tax_name']);
        $this->assertSame(['00001', '00002'], [substr($issued, -5), substr($new, -5)]);
    }

    public function test_rejects_an_invalid_body(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $id = $this->ownBusinessId();

        foreach ([null, ['name' => ""], ['tax_number' => null], ['language' => 'fr'], ['language' => ""]] as $body) {
            $this->assertEquals(400, $this->request('PATCH', $id, $body)->getStatusCode(), json_encode($body));
        }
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

    private function emitInvoice(array $fields = []): string
    {
        $response = $this->postInvoice($fields);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['invoice_number'];
    }

    private function postInvoice(array $fields): ResponseInterface
    {
        return $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "Bar Moix",
                'customer_tax_name' => "Moix SL",
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
                'customer_tax_address' => "C Major 1",
                'customer_tax_zip_code' => "07001",
                'date' => '2026-11-30',
                'lines' => [['amount' => 1250, 'concept' => 'Capsa', 'quantity' => 2, 'vat_percent' => 21]],
                ...$fields,
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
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

    private function getBusiness(int $id): array
    {
        return $this->decode($this->request('GET', $id));
    }

    private function patchBusiness(int $id, array $changes): array
    {
        return $this->decode($this->request('PATCH', $id, $changes));
    }

    private function request(string $method, int $id, mixed $body = null): ResponseInterface
    {
        return $this->client->request($method, "business/$id", [
            'body' => json_encode($body, JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function decode(ResponseInterface $response): array
    {
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    private function customerId(): int
    {
        return $this->listBusinesses()[0]['id'];
    }

    private function ownBusinessId(): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT account.business_id FROM account JOIN user ON user.id = account.main_user_id WHERE user.email = ?'
        );
        $stmt->execute([$this->email]);

        return (int) $stmt->fetchColumn();
    }

    private function countTaxIdentities(int $businessId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM tax_identity WHERE business_id = ?');
        $stmt->execute([$businessId]);

        return (int) $stmt->fetchColumn();
    }
}
