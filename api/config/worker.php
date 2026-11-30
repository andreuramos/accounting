<?php

require __DIR__ . '/../vendor/autoload.php';

$container = \App\Infrastructure\ContainerFactory::create();

$consumer = $container->get(\App\Infrastructure\Service\RedisEventConsumer::class);
$consumer();
