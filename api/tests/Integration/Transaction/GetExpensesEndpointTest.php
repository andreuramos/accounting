<?php

namespace Test\Integration\Transaction;

use Test\Integration\EndpointTest;

class GetExpensesEndpointTest extends EndpointTest
{
    private const INVOICE_NUMBER = 'GETEXPENSES-1';

    public function test_returns_status_200()
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");

        $response = $this->client->get('expense', [
            'headers' => [
                'Authorization' => "Bearer " . $this->authToken,
            ]
        ]);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_returns_created_expenses()
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");

        $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 100,
                'description' => "test_returns_created_expense",
                'date' => '2023-05-01',
                'category' => 'research_innovation',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
        ]);

        $response = $this->client->get('expense', [
            'headers' => ['Authorization' => "Bearer " . $this->authToken,]
        ]);

        $returnedExpenses = json_decode($response->getBody(), true);
        $this->assertCount(1, $returnedExpenses);
        $returnedExpense = $returnedExpenses[0];
        $this->assertEquals(100, $returnedExpense['amount_cents']);
        $this->assertEquals('test_returns_created_expense', $returnedExpense['description']);
        $this->assertEquals('2023-05-01', $returnedExpense['date']);
        $this->assertEquals('research_innovation', $returnedExpense['category']);
    }

    public function test_returns_logged_user_only_expenses()
    {
        $this->registerUser('other@GetExpensesEndpointTest.com', '1');
        $this->login('other@GetExpensesEndpointTest.com', '1');
        $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 10,
                'description' => 'should not be listed',
                'date' => '2023-06-10',
                'category' => 'fixed',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
        ]);

        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");

        $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 100,
                'description' => "expense from logged user",
                'date' => '2023-05-01',
                'category' => 'fixed',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
        ]);

        $response = $this->client->get('expense', [
            'headers' => ['Authorization' => "Bearer " . $this->authToken,]
        ]);

        $returnedExpenses = json_decode($response->getBody(), true);
        $this->assertCount(1, $returnedExpenses);
        $returnedExpense = $returnedExpenses[0];
        $this->assertEquals(100, $returnedExpense['amount_cents']);
        $this->assertEquals('expense from logged user', $returnedExpense['description']);
        $this->assertEquals('2023-05-01', $returnedExpense['date']);
    }

    public function test_does_not_return_incomes()
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");
        foreach (['income', 'expense'] as $direction) {
            $this->client->post($direction, [
                'body' => json_encode([
                    'amount' => 100,
                    'description' => "test_returns_only_$direction",
                    'date' => '2026-12-01',
                    'category' => 'fixed',
                ], JSON_THROW_ON_ERROR),
                'headers' => ['Authorization' => 'Bearer ' . $this->authToken]
            ]);
        }

        $response = $this->client->get('expense', [
            'headers' => ['Authorization' => "Bearer " . $this->authToken,]
        ]);

        $returnedExpenses = json_decode($response->getBody(), true);
        $this->assertEquals(['test_returns_only_expense'], array_column($returnedExpenses, 'description'));
    }

    public function test_returns_the_latest_first_with_their_invoice(): void
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");
        $headers = ['Authorization' => 'Bearer ' . $this->authToken];
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "test getexpenses",
                'tax_number' => "GETEXPENSES00TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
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
                'lines' => [
                    ['concept' => "Malt", 'quantity' => 1, 'amount' => 5000, 'vat_percent' => 21],
                    ['concept' => "Hops", 'quantity' => 3, 'amount' => 333, 'vat_percent' => 10],
                ],
                'category' => 'production',
                'concept' => 'Malt for batch 12',
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $this->assertEquals(201, $received->getStatusCode(), (string) $received->getBody());
        foreach (['2026-12-01', '2026-12-03'] as $date) {
            $this->client->post('expense', [
                'body' => json_encode([
                    'amount' => 100,
                    'description' => "test_returns_created_expense",
                    'date' => $date,
                    'category' => 'fixed',
                ], JSON_THROW_ON_ERROR),
                'headers' => $headers,
            ]);
        }

        $response = $this->client->get('expense', ['headers' => $headers]);

        $expenses = json_decode($response->getBody(), true);
        $this->assertEquals(['2026-12-03', '2026-12-02', '2026-12-01'], array_column($expenses, 'date'));
        $this->assertEquals([
            null,
            [
                'invoice_number' => self::INVOICE_NUMBER,
                'counterparty_name' => "SULLERICA",
                'paid_on' => '2026-12-04',
                'vat_amount_cents' => 1050 + 100,
                'total_amount_cents' => 5999 + 1150,
            ],
            null,
        ], array_column($expenses, 'invoice'), 'VAT rounded per line: 10% of 999 is 100');
        $this->assertEquals(
            ['test_returns_created_expense', 'Malt for batch 12', 'test_returns_created_expense'],
            array_column($expenses, 'description'),
        );
        $this->assertEquals(['fixed', 'production', 'fixed'], array_column($expenses, 'category'));
        $this->assertSame([false, true, false], array_column($expenses, 'deductible'), 'by default, by invoice');
        $this->assertSame([null, null, null], array_column($expenses, 'non_deductible_reason'));
    }

    public function test_returns_only_the_expenses_of_the_period_both_days_included(): void
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");
        $headers = ['Authorization' => 'Bearer ' . $this->authToken];
        foreach (['2026-09-30', '2026-10-01', '2026-12-31', '2027-01-01'] as $date) {
            $this->client->post('expense', [
                'body' => json_encode([
                    'amount' => 100,
                    'description' => "test_returns_created_expense",
                    'date' => $date,
                    'category' => 'fixed',
                ], JSON_THROW_ON_ERROR),
                'headers' => $headers,
            ]);
        }

        $response = $this->client->get('expense', [
            'query' => ['from' => '2026-10-01', 'to' => '2026-12-31'],
            'headers' => $headers,
        ]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $expenses = json_decode((string) $response->getBody(), true);
        $this->assertEquals(['2026-12-31', '2026-10-01'], array_column($expenses, 'date'));
    }

    public function test_a_malformed_date_returns_400(): void
    {
        $this->registerUser($this->email, "124");
        $this->login($this->email, "124");

        $response = $this->client->get('expense', [
            'query' => ['from' => '01/10/2026'],
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(
            ['error' => 'from: must be a date as YYYY-MM-DD'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $invoices = 'SELECT id FROM invoice WHERE number = "' . self::INVOICE_NUMBER . '"';
        $this->pdo->query("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)");
        $this->pdo->query("DELETE FROM transaction WHERE invoice_id IN ($invoices)");
        $this->pdo->query('DELETE FROM invoice WHERE number = "' . self::INVOICE_NUMBER . '"');
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM transaction WHERE description = "test_returns_created_expense"');
        $this->pdo->query('DELETE FROM transaction WHERE description = "expense from logged user"');
        $this->pdo->query('DELETE FROM transaction WHERE description = "should not be listed"');
        $this->pdo->query('DELETE FROM transaction WHERE description LIKE "test_returns_only_%"');
    }
}
