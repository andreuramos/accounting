<?php

namespace Test\Integration\Shared;

use Test\Integration\EndpointTest;

class RoutingTest extends EndpointTest
{
    public function test_unsupported_method_returns_405_with_allowed_methods(): void
    {
        $response = $this->client->post('invoice/1');

        $this->assertEquals(405, $response->getStatusCode());
        $this->assertEquals('GET, PATCH', $response->getHeaderLine('Allow'));
    }

    public function test_allowed_methods_of_a_path_are_all_listed(): void
    {
        // /user is served by GET and POST
        $response = $this->client->delete('user');

        $this->assertEquals(405, $response->getStatusCode());
        $allowed = array_map('trim', explode(',', $response->getHeaderLine('Allow')));
        sort($allowed);
        $this->assertEquals(['GET', 'POST'], $allowed);
    }

    public function test_unknown_path_returns_404(): void
    {
        $response = $this->client->get('does/not/exist');

        $this->assertEquals(404, $response->getStatusCode());
    }
}
