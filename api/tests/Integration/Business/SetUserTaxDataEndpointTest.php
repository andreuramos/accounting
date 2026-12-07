<?php

namespace Test\Integration\TaxIdentity;

use Test\Integration\EndpointTest;

class SetUserTaxDataEndpointTest extends EndpointTest
{
    public function test_unauthorized_returns_401()
    {
        $response = $this->client->post('user/tax_data');
        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_correct_request_returns_200()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");

        $response = $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "SET TAX DATA TEST",
                'tax_number' => "B07656565",
                'tax_address_street' => "Andreu Jaume Nadal 29",
                'tax_address_zip_code' => "07013",
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer '.$this->authToken ]
        ]);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_setting_tax_data_twice_returns_409()
    {
        $this->registerUser($this->email, "");
        $this->login($this->email, "");
        $post = fn (string $street) => $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "SET TAX DATA TEST",
                'tax_number' => "B07656566",
                'tax_address_street' => $street,
                'tax_address_zip_code' => "07013",
            ], JSON_THROW_ON_ERROR),
            'headers' => ['Authorization' => 'Bearer ' . $this->authToken],
        ]);

        $first = $post("First street 1");
        $second = $post("Second street 2");

        $this->assertEquals(200, $first->getStatusCode());
        $this->assertEquals(409, $second->getStatusCode());
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM tax_identity WHERE tax_number = "B07656566"');
        $this->assertEquals(1, $stmt->fetchColumn());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM tax_identity WHERE name = "SET TAX DATA TEST"');
    }
}
