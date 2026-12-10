<?php

namespace Test\Integration\User;

use GuzzleHttp\Exception\RequestException;
use Test\Integration\EndpointTest;

class GetUserEndpointTest extends EndpointTest
{
    public function test_unauthorized_returns_401()
    {
        $response = $this->client->get('user');
        $this->assertEquals(401, $response->getStatusCode());
    }

    public function test_status_200_when_credentials_succeed()
    {
        try{
            $this->registerUser($this->email,"mypass");
            $this->login($this->email, "mypass");

            $response = $this->client->get('user',[
                'headers' => [
                    'Authorization' => 'Bearer '.$this->authToken
                ]
            ]);
            $this->assertEquals(200, $response->getStatusCode());
        } catch (RequestException $e) {
            $this->fail($e->getMessage());
        }
    }

    public function test_returns_tax_data_once_it_is_set()
    {
        $this->registerUser($this->email, "mypass");
        $this->login($this->email, "mypass");
        $headers = ['Authorization' => 'Bearer ' . $this->authToken];

        $before = json_decode((string) $this->client->get('user', ['headers' => $headers])->getBody(), true);
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "Get User SL",
                'tax_number' => "GETUSER0001TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $after = json_decode((string) $this->client->get('user', ['headers' => $headers])->getBody(), true);

        $this->assertNull($before['tax_data']);
        $this->assertSame('Get User SL', $after['tax_data']['tax_name']);
        $this->assertSame('GETUSER0001TEST', $after['tax_data']['tax_number']);
        $this->assertSame('fake st 123', $after['tax_data']['tax_address_street']);
        $this->assertSame('07013', $after['tax_data']['tax_address_zip_code']);
    }

    public function test_the_tax_data_can_be_edited_through_their_business()
    {
        $this->registerUser($this->email, "mypass");
        $this->login($this->email, "mypass");
        $headers = ['Authorization' => 'Bearer ' . $this->authToken];
        $this->client->post('user/tax_data', [
            'body' => json_encode([
                'tax_name' => "Get User SL",
                'tax_number' => "GETUSER0001TEST",
                'tax_address_street' => 'fake st 123',
                'tax_address_zip_code' => '07013',
            ], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);
        $before = json_decode((string) $this->client->get('user', ['headers' => $headers])->getBody(), true);

        $response = $this->client->patch('business/' . $before['tax_data']['business_id'], [
            'body' => json_encode(['tax_address' => 'new st 4'], JSON_THROW_ON_ERROR),
            'headers' => $headers,
        ]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $after = json_decode((string) $this->client->get('user', ['headers' => $headers])->getBody(), true);
        $this->assertSame(
            array_replace($before['tax_data'], ['tax_address_street' => 'new st 4']),
            $after['tax_data'],
        );
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
        $this->pdo->query('DELETE FROM tax_identity WHERE tax_number = "GETUSER0001TEST";');
    }
}
