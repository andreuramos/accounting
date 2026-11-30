<?php

namespace App\Infrastructure;

enum Environment: string
{
    case DEV = 'DEV';
    case TEST = 'TEST';
    case STG = 'STG';
    case PROD = 'PROD';

    /**
     * Reads the ENV variable. Defaults to DEV when it is not set.
     */
    public static function current(): self
    {
        $value = getenv('ENV') ?: ($_ENV['ENV'] ?? $_SERVER['ENV'] ?? self::DEV->value);
        $environment = self::tryFrom(strtoupper($value));
        if (null === $environment) {
            throw new \RuntimeException(
                "Unknown ENV '$value', expected one of: "
                . implode(', ', array_column(self::cases(), 'value'))
            );
        }

        return $environment;
    }

    /**
     * Connection settings of this environment, as defined in config/connections.php.
     *
     * @return array{mysql: array<string, string|int>, redis: array<string, string|int>}
     */
    public function connections(): array
    {
        $connections = include __DIR__ . '/../../config/connections.php';

        return $connections[$this->value];
    }
}
