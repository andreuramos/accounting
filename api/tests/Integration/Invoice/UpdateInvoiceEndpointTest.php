<?php

namespace Integration\Invoice;

use Test\Integration\EndpointTest;

class UpdateInvoiceEndpointTest extends EndpointTest
{
    private const OWN_TAX_NUMBER = 'PAID0OWNEMITTER';
    private const OTHER_TAX_NUMBER = 'PAID0OTHEREMITR';
    private const CUSTOMER_TAX_NUMBER = 'PAID00CUSTOMER';
    private const TAX_NUMBERS = [self::OWN_TAX_NUMBER, self::OTHER_TAX_NUMBER, self::CUSTOMER_TAX_NUMBER];

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->patch('invoice/2026-00001', ['body' => '{"paid_on": null}']);

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_marks_an_invoice_paid(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();

        $response = $this->patchInvoice($number, ['paid_on' => '2026-12-01']);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame('2026-12-01', json_decode((string) $response->getBody(), true)['paid_on']);
        $this->assertSame('2026-12-01', $this->getInvoice($number)['paid_on']);
    }

    public function test_marks_a_paid_invoice_unpaid(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();
        $this->patchInvoice($number, ['paid_on' => '2026-12-01']);

        $response = $this->patchInvoice($number, ['paid_on' => null]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertNull($this->getInvoice($number)['paid_on']);
    }

    public function test_rejects_a_payment_before_the_invoice_date(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();

        $response = $this->patchInvoice($number, ['paid_on' => '2026-11-29']);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertSame(
            ['error' => 'paid_on: cannot be before the invoice date'],
            json_decode((string) $response->getBody(), true),
        );
        $this->assertNull($this->getInvoice($number)['paid_on']);
    }

    public function test_rejects_a_paid_date_that_is_not_a_date(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();

        $response = $this->patchInvoice($number, ['paid_on' => '01/12/2026']);

        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_requires_the_paid_date(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);
        $number = $this->emitInvoice();

        $response = $this->patchInvoice($number, []);

        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_unknown_invoice_returns_404(): void
    {
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->patchInvoice('does-not-exist', ['paid_on' => '2026-12-01']);

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_cannot_mark_another_account_invoice(): void
    {
        $this->loginWithBusiness($this->otherEmail(), self::OTHER_TAX_NUMBER);
        $number = $this->emitInvoice();
        $this->loginWithBusiness($this->email, self::OWN_TAX_NUMBER);

        $response = $this->patchInvoice($number, ['paid_on' => '2026-12-01']);

        $this->assertEquals(404, $response->getStatusCode());
        $stmt = $this->pdo->prepare(
            'SELECT invoice.paid_on FROM invoice JOIN tax_identity ON tax_identity.id = invoice.emitter_id ' .
            'WHERE tax_identity.tax_number = ? AND invoice.number = ?'
        );
        $stmt->execute([self::OTHER_TAX_NUMBER, $number]);
        $this->assertNull($stmt->fetchColumn());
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
                'tax_name' => "paid emitter $taxNumber",
                'tax_number' => $taxNumber,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertLessThan(300, $response->getStatusCode(), (string) $response->getBody());
    }

    private function emitInvoice(): string
    {
        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "Paid customer",
                'customer_tax_name' => "Paid customer SL",
                'customer_tax_number' => self::CUSTOMER_TAX_NUMBER,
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

    private function patchInvoice(string $number, array $body)
    {
        return $this->client->patch('invoice/' . rawurlencode($number), [
            'body' => json_encode($body, JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function getInvoice(string $number): array
    {
        $response = $this->client->get('invoice/' . rawurlencode($number), [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }
}
