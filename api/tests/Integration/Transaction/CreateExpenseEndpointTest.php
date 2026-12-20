<?php

namespace Test\Integration\Transaction;

use Test\Integration\EndpointTest;

class CreateExpenseEndpointTest extends EndpointTest
{
    public function test_expense_can_be_created()
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");

        $response = $this->client->post('expense',[
            'body' => json_encode([
                'amount' => 3000,
                'description' => "test_expense_created",
                'date' => "2023-04-25",
                'category' => 'production',
            ], JSON_THROW_ON_ERROR),
            'headers' => [
                'Authorization' => 'Bearer ' . $this->authToken
            ]
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertArrayHasKey('id', json_decode($response->getBody(), true));
    }

    public function test_an_expense_without_amount_is_refused(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");

        $response = $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 0,
                'description' => "test_expense_created",
                'date' => "2023-04-25",
                'category' => 'production',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(
            ['error' => 'amount: must be a whole number greater than 0'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function test_an_expense_without_category_is_refused(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");

        $response = $this->client->post('expense', [
            'body' => json_encode([
                'amount' => 3000,
                'description' => "test_expense_created",
                'date' => "2023-04-25",
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(
            ['error' => 'category: must be one of production, fixed, material, research_innovation'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM transaction WHERE description="test_expense_created";');
    }
}
