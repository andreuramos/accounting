<?php

namespace Test\Integration\Invoice;

use PDO;
use Test\Integration\EndpointTest;

class EmitInvoiceEndpointTest extends EndpointTest
{
    private string $invoiceNumber = '';

    public function test_unauthorized_fails()
    {
        $response = $this->client->post('invoice');

        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_no_business_authorized_user_fails()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");

        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "CUSTOMER Bar",
                'customer_tax_name' => "Jaume de s'Atomic",
                'customer_tax_number' => "435678122F",
                'customer_tax_address' => "Cardenal despuig 41",
                'customer_tax_zip_code' => "07013",
                'date' => '2023-06-27',
                'lines' => [
                    [
                        'amount' => 1000,
                        'concept' => 'Caja de 12 Moixes',
                        'vat_percent' => 21,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->markTestIncomplete("Needs to receive a 400 instead of a 500");
        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_no_lines_fails()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "CUSTOMER Bar",
                'customer_tax_name' => "Jaume de s'Atomic",
                'customer_tax_number' => "435678122F",
                'customer_tax_address' => "Cardenal despuig 41",
                'customer_tax_zip_code' => "07013",
                'date' => '2023-06-27',
                'lines' => [],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->markTestIncomplete("Needs to receive a 400 instead of a 500");
        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_authorized_returns_invoice_number()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "CUSTOMER Bar",
                'customer_tax_name' => "Jaume de s'Atomic",
                'customer_tax_number' => "435678122F",
                'customer_tax_address' => "Cardenal despuig 41",
                'customer_tax_zip_code' => "07013",
                'date' => '2023-06-27',
                'lines' => [
                    [
                        'amount' => 1000,
                        'concept' => 'Capsa de 12 Moixes',
                        'quantity' => 1,
                        'vat_percent' => 21,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $decodedResponse = json_decode($response->getBody(), true);
        $this->invoiceNumber = $decodedResponse['invoice_number'];
        $this->assertArrayHasKey('invoice_number', $decodedResponse);
        $this->assertInvoiceExistsInDatabase($this->invoiceNumber);
    }

    public function test_exempt_and_surcharged_lines_are_accepted_and_income_is_the_base()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "CUSTOMER Bar",
                'customer_tax_name' => "Jaume de s'Atomic",
                'customer_tax_number' => "435678122F",
                'customer_tax_address' => "Cardenal despuig 41",
                'customer_tax_zip_code' => "07013",
                'date' => '2023-06-27',
                'lines' => [
                    ['amount' => 1000, 'concept' => 'Exempt course', 'quantity' => 3, 'vat_percent' => 0],
                    [
                        'amount' => 500,
                        'concept' => 'Capsa',
                        'quantity' => 1,
                        'vat_percent' => 21,
                        'equivalence_surcharge_percent' => 5.2,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->invoiceNumber = json_decode((string) $response->getBody(), true)['invoice_number'];
        $stmt = $this->pdo->prepare(
            'SELECT income.amount FROM transaction AS income JOIN invoice ON invoice.id = income.invoice_id
            JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id
            JOIN account ON account.business_id = emitter.business_id
            JOIN user ON user.account_id = account.id
            WHERE invoice.number = :number AND user.email = :email AND income.direction = "income"'
        );
        $stmt->execute([':number' => $this->invoiceNumber, ':email' => $this->email]);
        $this->assertEquals(3500, $stmt->fetchColumn());
    }

    public function test_equivalence_surcharge_not_matching_the_vat_fails()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $response = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "CUSTOMER Bar",
                'customer_tax_name' => "Jaume de s'Atomic",
                'customer_tax_number' => "435678122F",
                'customer_tax_address' => "Cardenal despuig 41",
                'customer_tax_zip_code' => "07013",
                'date' => '2023-06-27',
                'lines' => [
                    [
                        'amount' => 500,
                        'concept' => 'Olives',
                        'quantity' => 1,
                        'vat_percent' => 10,
                        'equivalence_surcharge_percent' => 5.2,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(400, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringContainsString('does not go with 10.00 % VAT', (string) $response->getBody());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM tax_identity WHERE tax_number = "435678122F";');
        $this->pdo->query('DELETE FROM tax_identity WHERE tax_number = "EMIT0012300TEST";');
        if ($this->invoiceNumber) {
            $this->pdo->query('DELETE FROM invoice_line WHERE invoice_id IN (SELECT id from invoice WHERE number="'. $this->invoiceNumber.'")');
            $this->pdo->query('DELETE FROM transaction WHERE invoice_id IN (SELECT id FROM invoice WHERE number="' . $this->invoiceNumber . '")');
            $this->pdo->query('DELETE FROM invoice WHERE number = "'.$this->invoiceNumber.'"');
        }
    }

    private function setBusinessData(): void
    {
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "test emitinvoice",
                'tax_number' => "EMIT0012300TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013'
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function assertInvoiceExistsInDatabase(string $invoiceNumber): void
    {
        $invoice_stmt = $this->pdo->prepare(
            'SELECT invoice.id FROM invoice
            JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id
            JOIN account ON account.business_id = emitter.business_id
            JOIN user ON user.account_id = account.id
            WHERE invoice.number = :invoice_number AND user.email = :email'
        );
        $invoice_stmt->bindParam(':invoice_number', $invoiceNumber);
        $invoice_stmt->bindParam(':email', $this->email);
        $invoice_stmt->execute();
        $invoice_id = $invoice_stmt->fetch();
        $this->assertNotFalse($invoice_id);
        $this->assertArrayHasKey('id', $invoice_id);
        
        $income_stmt = $this->pdo->prepare('SELECT * FROM transaction WHERE invoice_id = :invoice_id AND direction = "income";');
        $income_stmt->bindParam(':invoice_id', $invoice_id['id']);
        $income_stmt->execute();
        $income = $income_stmt->fetch();
        $this->assertNotFalse($income);
    }
}
