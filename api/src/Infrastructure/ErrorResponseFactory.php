<?php

namespace App\Infrastructure;

use Symfony\Component\HttpFoundation\Response;

class ErrorResponseFactory
{
    private readonly \Closure $log;

    public function __construct(
        private readonly Environment $environment,
        ?\Closure $log = null,
    ) {
        $this->log = $log ?? error_log(...);
    }

    public function fromThrowable(\Throwable $exception): Response
    {
        $status = $this->statusOf($exception);
        if ($status < Response::HTTP_INTERNAL_SERVER_ERROR) {
            return $this->plainText($exception->getMessage(), $status);
        }

        ($this->log)((string)$exception);

        return $this->plainText($this->describeServerError($exception), $status);
    }

    private function statusOf(\Throwable $exception): int
    {
        $code = $exception->getCode();
        $isHttpErrorStatus = is_int($code) && $code >= 400 && isset(Response::$statusTexts[$code]);

        return $isHttpErrorStatus ? $code : Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    private function describeServerError(\Throwable $exception): string
    {
        if (!$this->showsErrorDetails()) {
            return 'Internal server error';
        }

        return get_class($exception) . ":\n"
            . $exception->getMessage() . "\n\n"
            . $exception->getTraceAsString();
    }

    private function showsErrorDetails(): bool
    {
        return in_array($this->environment, [Environment::DEV, Environment::TEST], true);
    }

    private function plainText(string $content, int $status): Response
    {
        return new Response($content, $status, ['Content-Type' => 'text/plain']);
    }
}
