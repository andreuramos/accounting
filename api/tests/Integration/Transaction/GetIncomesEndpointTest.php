<?php

namespace Test\Integration\Transaction;

use Test\Integration\EndpointTest;

class GetIncomesEndpointTest extends EndpointTest
{
    private const TAX_NUMBER = 'GETINCOMES00TEST';

    public function test_returns_stored_incomes()
    {
        $this->registerUser($this->email, "123");
        $this->login($this->email, "123");

        $this->client->post('income', [
            'body' => json_encode([
                'amount' => 100,
                'description' => "test_returns_created_income",
                'date' => '2023-05-01'
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
        ]);

        $response = $this->client->get('income', [
            'headers' => ['Authorization' => "Bearer " . $this->authToken,]
        ]);

        $returnedIncomes = json_decode($response->getBody(), true);
        $this->assertCount(1, $returnedIncomes);
        $returnedIncome = $returnedIncomes[0];
        $this->assertEquals(100, $returnedIncome['amount_cents']);
        $this->assertEquals('test_returns_created_income', $returnedIncome['description']);
        $this->assertEquals('2023-05-01', $returnedIncome['date']);
    }

    public function test_does_not_return_expenses()
    {
        $this->registerUser($this->email, "123");
        $this->login($this->email, "123");
        foreach (['income', 'expense'] as $direction) {
            $this->client->post($direction, [
                'body' => json_encode([
                    'amount' => 100,
                    'description' => "test_returns_only_$direction",
                    'date' => '2026-12-01',
                    'category' => 'fixed',
                    'deductible' => true,
                ], JSON_THROW_ON_ERROR),
                'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
            ]);
        }

        $response = $this->client->get('income', [
            'headers' => ['Authorization' => "Bearer " . $this->authToken,]
        ]);

        $returnedIncomes = json_decode($response->getBody(), true);
        $this->assertEquals(['test_returns_only_income'], array_column($returnedIncomes, 'description'));
        $this->assertNull($returnedIncomes[0]['category']);
        $this->assertNull($returnedIncomes[0]['deductible']);
        $this->assertNull($returnedIncomes[0]['non_deductible_reason']);
    }

    public function test_returns_the_latest_first_with_their_invoice(): void
    {
        $this->registerUser($this->email, "123");
        $this->login($this->email, "123");
        $headers = ['Authorization' => 'Bearer ' . $this->authToken];
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "test getincomes",
                'tax_number' => self::TAX_NUMBER,
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $emitted = $this->client->post('invoice', [
            'body' => json_encode([
                'customer_name' => "ATOMIC GARDEN",
                'customer_tax_name' => "Atomic Garden SL",
                'customer_tax_number' => "B076546547",
                'customer_tax_address' => 'Cardenal Despuig 41',
                'customer_tax_zip_code' => '07013',
                'date' => '2026-12-02',
                'lines' => [['concept' => "Beer", 'quantity' => 1, 'amount' => 5000, 'vat_percent' => 21]],
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $this->assertEquals(200, $emitted->getStatusCode(), (string) $emitted->getBody());
        $invoiceNumber = json_decode((string) $emitted->getBody(), true)['invoice_number'];
        $paid = $this->client->patch("invoice/$invoiceNumber", [
            'body' => json_encode(['paid_on' => '2026-12-04'], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $this->assertEquals(200, $paid->getStatusCode(), (string) $paid->getBody());
        foreach (['2026-12-01', '2026-12-03'] as $date) {
            $this->client->post('income', [
                'body' => json_encode([
                    'amount' => 100,
                    'description' => "test_returns_created_income",
                    'date' => $date,
                ], JSON_THROW_ON_ERROR),
                'headers' => $headers,
            ]);
        }

        $response = $this->client->get('income', ['headers' => $headers]);

        $incomes = json_decode((string) $response->getBody(), true);
        $this->assertEquals(['2026-12-03', '2026-12-02', '2026-12-01'], array_column($incomes, 'date'));
        $this->assertEquals([
            null,
            [
                'invoice_number' => $invoiceNumber,
                'counterparty_name' => "ATOMIC GARDEN",
                'paid_on' => '2026-12-04',
                'vat_amount_cents' => 1050,
                'total_amount_cents' => 6050,
            ],
            null,
        ], array_column($incomes, 'invoice'));
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $emitters = 'SELECT id FROM tax_identity WHERE tax_number = "' . self::TAX_NUMBER . '"';
        $invoices = "SELECT id FROM invoice WHERE emitter_id IN ($emitters)";
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM invoice WHERE emitter_id IN ($emitters)");
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM transaction WHERE description = "test_returns_created_income"');
        $this->pdo->query('DELETE FROM transaction WHERE description LIKE "test_returns_only_%"');

    }
}
