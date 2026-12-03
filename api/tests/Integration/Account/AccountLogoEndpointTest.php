<?php

namespace Test\Integration\Account;

use App\Domain\ValueObject\Logo;
use Test\Fixtures\Image;
use Test\Integration\EndpointTest;

class AccountLogoEndpointTest extends EndpointTest
{
    public function test_unauthorized_returns_401(): void
    {
        $this->assertEquals(401, $this->client->get('account/logo')->getStatusCode());
        $this->assertEquals(401, $this->client->put('account/logo', ['body' => Image::png()])->getStatusCode());
        $this->assertEquals(401, $this->client->delete('account/logo')->getStatusCode());
    }

    public function test_no_logo_returns_404(): void
    {
        $this->registerAndLogin();

        $this->assertEquals(404, $this->getLogo()->getStatusCode());
    }

    public function test_uploads_and_returns_the_logo(): void
    {
        $this->registerAndLogin();
        $png = Image::png();

        $uploadResponse = $this->putLogo($png);
        $response = $this->getLogo();

        $this->assertEquals(200, $uploadResponse->getStatusCode());
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertSame('image/png', $response->getHeaderLine('Content-Type'));
        $this->assertSame($png, (string) $response->getBody());
    }

    public function test_replaces_the_logo(): void
    {
        $this->registerAndLogin();
        $jpeg = Image::jpeg();
        $this->putLogo(Image::png());

        $this->putLogo($jpeg);
        $response = $this->getLogo();

        $this->assertSame('image/jpeg', $response->getHeaderLine('Content-Type'));
        $this->assertSame($jpeg, (string) $response->getBody());
    }

    public function test_deletes_the_logo(): void
    {
        $this->registerAndLogin();
        $this->putLogo(Image::png());

        $response = $this->client->delete('account/logo', ['headers' => $this->authHeaders()]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(404, $this->getLogo()->getStatusCode());
    }

    public function test_other_image_types_return_400(): void
    {
        $this->registerAndLogin();

        $this->assertEquals(400, $this->putLogo(Image::gif())->getStatusCode());
        $this->assertEquals(404, $this->getLogo()->getStatusCode());
    }

    public function test_logo_over_1_mb_returns_413(): void
    {
        $this->registerAndLogin();

        $response = $this->putLogo(Image::png() . str_repeat("\0", Logo::MAX_BYTES));

        $this->assertEquals(413, $response->getStatusCode());
        $this->assertEquals(404, $this->getLogo()->getStatusCode());
    }

    public function tearDown(): void
    {
        if ($this->authToken) {
            $this->client->delete('account/logo', ['headers' => $this->authHeaders()]);
        }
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

    private function putLogo(string $content)
    {
        return $this->client->put('account/logo', ['body' => $content, 'headers' => $this->authHeaders()]);
    }

    private function getLogo()
    {
        return $this->client->get('account/logo', ['headers' => $this->authHeaders()]);
    }
}
