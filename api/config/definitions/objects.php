<?php

use App\Application\Listeners\RenderInvoiceOnInvoiceEmitted;
use App\Application\Service\EventDispatcher;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Auth\JWTGenerator;
use App\Infrastructure\Auth\JWTRefreshTokenGenerator;
use App\Infrastructure\Environment;
use App\Infrastructure\Service\LocalAttachmentStorage;
use App\Infrastructure\Service\LocalFileDeleter;
use App\Infrastructure\Service\LocalFileReader;
use App\Infrastructure\Service\LocalFileSaver;
use Predis\Client as RedisClient;
use Predis\ClientInterface as RedisClientInterface;

require_once __DIR__ . '/../../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__.'/../..');
$dotenv->load();

$connections = Environment::current()->connections();
$mysql = $connections['mysql'];
$redis = $connections['redis'];

return [
    PDO::class => new PDO(
        "{$mysql['driver']}:host={$mysql['host']};port={$mysql['port']};dbname={$mysql['name']}",
        $mysql['user'],
        $mysql['password'],
    ),
    JWTGenerator::class => new JWTGenerator(
        env('JWT_SIGNATURE_KEY'),
        env('JWT_TTL'),
    ),
    JWTDecoder::class => new JWTDecoder(
        env('JWT_SIGNATURE_KEY')
    ),
    JWTRefreshTokenGenerator::class => new JWTRefreshTokenGenerator(
        env('JWT_SIGNATURE_KEY'),
        env('JWT_REFRESH_TTL')
    ),
    // a Docker volume outside api/, which nginx serves in ops/prod.conf
    LocalAttachmentStorage::class => new LocalAttachmentStorage(
        getenv('ATTACHMENT_DIRECTORY') ?: '/attachments'
    ),
    LocalFileSaver::class => new LocalFileSaver(
        env('FILE_DIRECTORY')
    ),
    LocalFileReader::class => new LocalFileReader(
        env('FILE_DIRECTORY')
    ),
    LocalFileDeleter::class => new LocalFileDeleter(
        env('FILE_DIRECTORY')
    ),
    // Predis connects lazily, on the first command
    RedisClientInterface::class => new RedisClient([
        'scheme' => 'tcp',
        'host' => $redis['host'],
        'port' => $redis['port'],
        'database' => $redis['database'],
    ]),
    EventDispatcher::class => DI\create()->constructor([
        InvoiceEmittedEvent::class => [
            DI\get(RenderInvoiceOnInvoiceEmitted::class),
        ],
    ]),
];
