<?php

namespace Test\Unit\Infrastructure;

use App\Infrastructure\Environment;
use App\Infrastructure\ErrorResponseFactory;
use PHPUnit\Framework\TestCase;

class ErrorResponseFactoryTest extends TestCase
{
    private array $logged = [];

    /** @dataProvider environmentsHidingDetails */
    public function test_hides_the_details_of_a_server_error(Environment $environment): void
    {
        $response = $this->factory($environment)->fromThrowable(new \RuntimeException('secret path'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal server error', $response->getContent());
        $this->assertSame('text/plain', $response->headers->get('Content-Type'));
    }

    public function environmentsHidingDetails(): array
    {
        return ['STG' => [Environment::STG], 'PROD' => [Environment::PROD]];
    }

    /** @dataProvider environmentsShowingDetails */
    public function test_shows_the_details_of_a_server_error(Environment $environment): void
    {
        $response = $this->factory($environment)->fromThrowable(new \RuntimeException('secret path'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringStartsWith("RuntimeException:\nsecret path\n\n#0 ", $response->getContent());
    }

    public function environmentsShowingDetails(): array
    {
        return ['DEV' => [Environment::DEV], 'TEST' => [Environment::TEST]];
    }

    public function test_logs_a_server_error_with_its_trace(): void
    {
        $this->factory(Environment::PROD)->fromThrowable(new \RuntimeException('secret path'));

        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('RuntimeException: secret path', $this->logged[0]);
        $this->assertStringContainsString('Stack trace:', $this->logged[0]);
    }

    public function test_answers_the_status_and_message_of_a_client_error(): void
    {
        $response = $this->factory(Environment::PROD)->fromThrowable(
            new \RuntimeException('invoice already exists', 400)
        );

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('invoice already exists', $response->getContent());
        $this->assertSame([], $this->logged);
    }

    /** @dataProvider codesThatAreNotErrorStatuses */
    public function test_answers_a_server_error_when_the_code_is_not_an_error_status(\Throwable $exception): void
    {
        $response = $this->factory(Environment::PROD)->fromThrowable($exception);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal server error', $response->getContent());
    }

    public function codesThatAreNotErrorStatuses(): array
    {
        $pdoException = new \PDOException('integrity constraint violation');
        $sqlState = new \ReflectionProperty(\Exception::class, 'code');
        $sqlState->setValue($pdoException, '23000');

        return [
            'no code' => [new \RuntimeException('failure')],
            'success status' => [new \RuntimeException('failure', 200)],
            'unknown status' => [new \RuntimeException('failure', 499)],
            'SQLSTATE string' => [$pdoException],
        ];
    }

    private function factory(Environment $environment): ErrorResponseFactory
    {
        return new ErrorResponseFactory($environment, function (string $message): void {
            $this->logged[] = $message;
        });
    }
}
