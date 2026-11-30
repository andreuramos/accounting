<?php

/*
 * Connections for each environment, selected by the ENV variable
 * (see App\Infrastructure\Environment). To add a connector, add its
 * settings to every environment and read them in config/definitions/objects.php.
 */

$fromEnv = static fn (string $name, $default = null) => getenv($name) ?: ($_ENV[$name] ?? $default);

$mysqlFromEnv = static fn () => [
    'driver' => $fromEnv('DB_DRIVER', 'mysql'),
    'host' => $fromEnv('DB_HOST'),
    'port' => (int) $fromEnv('DB_PORT', 3306),
    'name' => $fromEnv('DB_NAME'),
    'user' => $fromEnv('DB_USER'),
    'password' => $fromEnv('DB_PWD'),
];

$redisFromEnv = static fn () => [
    'host' => $fromEnv('REDIS_HOST', 'redis'),
    'port' => (int) $fromEnv('REDIS_PORT', 6379),
    'database' => (int) $fromEnv('REDIS_DB', 0),
];

return [
    'DEV' => [
        'mysql' => $mysqlFromEnv(),
        'redis' => $redisFromEnv(),
    ],
    // Throwaway database from docker-compose.test.yml, removed after the tests.
    // Redis database 1 keeps test events away from the dev worker, which reads database 0.
    'TEST' => [
        'mysql' => [
            'driver' => 'mysql',
            'host' => 'mysql-test',
            'port' => 3306,
            'name' => 'accounting-test',
            'user' => 'accounting',
            'password' => 'accpwd',
        ],
        'redis' => [
            'host' => 'redis',
            'port' => 6379,
            'database' => 1,
        ],
    ],
    'STG' => [
        'mysql' => $mysqlFromEnv(),
        'redis' => $redisFromEnv(),
    ],
    'PROD' => [
        'mysql' => $mysqlFromEnv(),
        'redis' => $redisFromEnv(),
    ],
];
