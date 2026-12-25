<?php

namespace Integration\Invoice;

use Test\Integration\EndpointTest;

class ReceiveInvoiceEndpointTest extends EndpointTest
{
    const BASE_REQUEST = [
        'provider_name' => "SULLERICA",
        'provider_tax_name' => "Sullerica SL",
        'provider_tax_number' => "B076546546",
        'provider_tax_address' => 'Camp Llarg 20',
        'provider_tax_zip_code' => '07130',
        'date' => '2024-01-03',
        'lines' => [
            ['concept' => "Lot 3 cervesa moixa", 'quantity' => 1, 'amount' => 3000_00, 'vat_percent' => 21],
        ],
        'category' => 'production',
        'concept' => 'Malt for batch 12',
    ];

    public function test_unauthorized_fails(): void
    {
        $response = $this->client->post('invoice/receive');
        
        $this->assertEquals(401, $response->getStatusCode());
    }
    
    public function test_correct_request_returns_201(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();
        
        $request = array_merge(self::BASE_REQUEST, [
            'invoice_number' => '20230000232',
        ]);
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        
        self::assertEquals(201, $response->getStatusCode());
        $expenseId = json_decode((string) $response->getBody(), true)['expense_id'];
        $expense = $this->client->get("expense/$expenseId", [
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        self::assertEquals('20230000232', json_decode((string) $expense->getBody(), true)['invoice']['invoice_number']);
        $this->deleteInvoice('20230000232');
    }
    
    public function test_vat_exempt_invoice_returns_201(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = array_merge(self::BASE_REQUEST, [
            'invoice_number' => '20230000233',
            'lines' => [['concept' => "Insurance", 'quantity' => 1, 'amount' => 120_00, 'vat_percent' => 0]],
        ]);
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
        $this->deleteInvoice('20230000233');
    }

    public function test_keeps_each_line_with_its_vat_rate_and_the_expense_is_the_base_with_its_concept(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = array_merge(self::BASE_REQUEST, [
            'invoice_number' => '20230000235',
            'lines' => [
                ['concept' => "Malt", 'quantity' => 2, 'amount' => 100_00, 'vat_percent' => 10],
                ['concept' => "Labels", 'quantity' => 1, 'amount' => 50_00, 'vat_percent' => 21],
            ],
        ]);
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
        $lines = $this->pdo->query(
            'SELECT product, quantity, amount_cents, vat_percent FROM invoice_line ' .
            'JOIN invoice ON invoice.id = invoice_line.invoice_id ' .
            'WHERE invoice.number = "20230000235" ORDER BY position'
        )->fetchAll(\PDO::FETCH_ASSOC);
        self::assertEquals([
            ['product' => "Malt", 'quantity' => 2, 'amount_cents' => 100_00, 'vat_percent' => 10],
            ['product' => "Labels", 'quantity' => 1, 'amount_cents' => 50_00, 'vat_percent' => 21],
        ], $lines);
        $expense = $this->pdo->query(
            'SELECT transaction.direction, transaction.amount, transaction.description, transaction.category, ' .
            'transaction.deductible, transaction.non_deductible_reason ' .
            'FROM transaction ' .
            'JOIN invoice ON invoice.id = transaction.invoice_id WHERE invoice.number = "20230000235"'
        )->fetch(\PDO::FETCH_ASSOC);
        self::assertEquals(
            [
                'direction' => 'expense',
                'amount' => 250_00,
                'description' => 'Malt for batch 12',
                'category' => 'production',
                'deductible' => 1,
                'non_deductible_reason' => null,
            ],
            $expense,
        );
        $this->deleteInvoice('20230000235');
    }

    public function test_records_the_expense_not_deductible_with_its_reason(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = self::BASE_REQUEST + [
            'invoice_number' => '20230000238',
            'deductible' => false,
            'non_deductible_reason' => 'Personal use',
        ];
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
        $expense = $this->pdo->query(
            'SELECT transaction.deductible, transaction.non_deductible_reason FROM transaction ' .
            'JOIN invoice ON invoice.id = transaction.invoice_id WHERE invoice.number = "20230000238"'
        )->fetch(\PDO::FETCH_ASSOC);
        self::assertEquals(['deductible' => 0, 'non_deductible_reason' => 'Personal use'], $expense);
        $this->deleteInvoice('20230000238');
    }

    public function test_an_invoice_without_lines_returns_400(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = array_merge(self::BASE_REQUEST, ['invoice_number' => '20230000236', 'lines' => []]);
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(400, $response->getStatusCode());
    }

    public function test_an_invoice_without_category_returns_400(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = array_diff_key(self::BASE_REQUEST, ['category' => null]) + ['invoice_number' => '20230000237'];
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(400, $response->getStatusCode());
        self::assertEquals(
            ['error' => 'category: must be one of production, fixed, material, research_innovation'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function test_an_invoice_without_concept_returns_400(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $request = array_diff_key(self::BASE_REQUEST, ['concept' => null]) + ['invoice_number' => '20230000239'];
        $response = $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        self::assertEquals(400, $response->getStatusCode());
        self::assertEquals(
            ['error' => 'concept: must be a non-empty text'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function test_repeated_invoice_returns_400(): void
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $first_request = array_merge(self::BASE_REQUEST, [
            'invoice_number' => '20230000233',
        ]);
        $this->client->post('invoice/receive', [
            'body' => json_encode($first_request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $second_request = array_merge(self::BASE_REQUEST, [
            'invoice_number' => '20230000233',
        ]);
        $second_response = $this->client->post('invoice/receive', [
            'body' => json_encode($second_request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        
        self::assertEquals(400, $second_response->getStatusCode());
        $this->deleteInvoice('20230000233');
    }

    public function test_another_account_can_record_the_same_supplier_invoice(): void
    {
        $request = array_merge(self::BASE_REQUEST, ['invoice_number' => '20230000234']);
        $receive = fn () => $this->client->post('invoice/receive', [
            'body' => json_encode($request),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
        $this->registerUser($this->otherEmail(), "");
        $this->login($this->otherEmail(), "");
        $this->setBusinessData();
        $receive();
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $this->setBusinessData();

        $response = $receive();

        self::assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
        $this->deleteInvoice('20230000234');
        $this->deleteUser($this->otherEmail());
        $this->deleteUser($this->email);
    }

    private function otherEmail(): string
    {
        return 'other-' . $this->email;
    }

    private function setBusinessData(): void
    {
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "test receiveinvoice",
                'tax_number' => "RECEIV0012300TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013'
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);
    }

    private function deleteInvoice(string $invoice_number)
    {
        $invoices = 'SELECT id FROM invoice WHERE number = :number';
        $this->pdo->prepare("DELETE FROM invoice_line WHERE invoice_id IN ($invoices)")
            ->execute([':number' => $invoice_number]);
        $this->pdo->prepare("DELETE FROM transaction WHERE invoice_id IN ($invoices)")
            ->execute([':number' => $invoice_number]);
        $this->pdo->prepare('DELETE FROM invoice WHERE number = :number')->execute([':number' => $invoice_number]);
    }
}