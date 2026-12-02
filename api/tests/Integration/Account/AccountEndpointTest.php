<?php

namespace Test\Integration\Account;

use Test\Integration\EndpointTest;

class AccountEndpointTest extends EndpointTest
{
    public function test_unauthorized_returns_401(): void
    {
        $this->assertEquals(401, $this->client->get('account')->getStatusCode());
        $this->assertEquals(401, $this->client->patch('account')->getStatusCode());
    }

    public function test_iban_is_empty_for_a_new_account(): void
    {
        $this->registerAndLogin();

        $response = $this->client->get('account', ['headers' => $this->authHeaders()]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertSame(['iban' => null], json_decode((string) $response->getBody(), true));
    }

    public function test_sets_and_removes_the_iban(): void
    {
        $this->registerAndLogin();

        $setResponse = $this->patchAccount(['iban' => 'es91 2100 0418 4502 0005 1332']);
        $afterSet = $this->getAccount();
        $this->patchAccount(['iban' => null]);
        $afterRemove = $this->getAccount();

        $this->assertEquals(200, $setResponse->getStatusCode());
        $this->assertSame('ES9121000418450200051332', $afterSet['iban']);
        $this->assertNull($afterRemove['iban']);
    }

    public function test_invalid_iban_returns_400_and_keeps_the_previous_one(): void
    {
        $this->registerAndLogin();
        $this->patchAccount(['iban' => 'ES9121000418450200051332']);

        $response = $this->patchAccount(['iban' => 'ES9221000418450200051332']);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertSame('ES9121000418450200051332', $this->getAccount()['iban']);
    }

    public function test_non_string_iban_returns_400(): void
    {
        $this->registerAndLogin();

        $this->assertEquals(400, $this->patchAccount(['iban' => 1234])->getStatusCode());
    }

    public function test_missing_iban_returns_400(): void
    {
        $this->registerAndLogin();

        $this->assertEquals(400, $this->patchAccount([])->getStatusCode());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->deleteUser($this->email);
    }

    private function registerAndLogin(): void
    {
        $this->registerUser($this->email, 'mypass');
        $this->login($this->email, 'mypass');
    }

    private function authHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->authToken];
    }

    private function patchAccount(array $body)
    {
        return $this->client->patch('account', [
            'body' => json_encode($body, JSON_THROW_ON_ERROR),
            'headers' => $this->authHeaders(),
        ]);
    }

    private function getAccount(): array
    {
        $response = $this->client->get('account', ['headers' => $this->authHeaders()]);

        return json_decode((string) $response->getBody(), true);
    }
}
