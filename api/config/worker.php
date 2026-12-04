<?php

require __DIR__ . '/../vendor/autoload.php';

\App\Infrastructure\PhpErrorHandler::register();

$container = \App\Infrastructure\ContainerFactory::create();

$consumer = $container->get(\App\Infrastructure\Service\RedisEventConsumer::class);

try {
    $consumer();
} catch (\Throwable $throwable) {
    // exiting lets docker restart the worker with fresh connections
    fwrite(STDERR, "worker stopped: $throwable\n");
    exit(1);
}
