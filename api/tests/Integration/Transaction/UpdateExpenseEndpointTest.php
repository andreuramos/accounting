<?php

namespace Test\Integration\Transaction;

use Test\Integration\EndpointTest;

class UpdateExpenseEndpointTest extends EndpointTest
{
    private const DESCRIPTION = 'test_update_expense';

    public function test_sets_the_category_of_an_expense(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $id = $this->create('expense');

        $response = $this->patchCategory($id, 'research_innovation');

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame('research_innovation', json_decode((string) $response->getBody(), true)['category']);
        $listed = json_decode((string) $this->client->get('expense', ['headers' => $this->headers()])->getBody(), true);
        $this->assertSame(['research_innovation'], array_column($listed, 'category'));
    }

    public function test_an_unknown_category_returns_400(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $id = $this->create('expense');

        $response = $this->patchCategory($id, 'beer');

        $this->assertEquals(400, $response->getStatusCode());
    }

    public function test_an_income_is_not_found(): void
    {
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");
        $id = $this->create('income');

        $response = $this->patchCategory($id, 'fixed');

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function test_the_expense_of_another_account_is_not_found(): void
    {
        $this->registerUser($this->otherEmail(), "pass");
        $this->login($this->otherEmail(), "pass");
        $id = $this->create('expense');
        $this->registerUser($this->email, "pass");
        $this->login($this->email, "pass");

        $response = $this->patchCategory($id, 'fixed');

        $this->assertEquals(404, $response->getStatusCode());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
        $this->deleteUser($this->otherEmail());
        $this->pdo->query('DELETE FROM transaction WHERE description = "' . self::DESCRIPTION . '"');
    }

    private function create(string $direction): int
    {
        $response = $this->client->post($direction, [
            'body' => json_encode([
                'amount' => 1250,
                'description' => self::DESCRIPTION,
                'date' => '2026-12-01',
                'category' => 'production',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['id'];
    }

    private function patchCategory(int $id, string $category)
    {
        return $this->client->patch("expense/$id", [
            'body' => json_encode(['category' => $category], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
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
