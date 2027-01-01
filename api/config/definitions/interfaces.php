<?php

use App\Application\Auth\AuthTokenDecoderInterface;
use App\Application\Auth\AuthTokenGeneratorInterface;
use App\Application\Service\EventPublisherInterface;
use App\Application\Service\UnitOfWorkInterface;
use App\Application\UseCase\RefreshToken\RefreshTokenGeneratorInterface;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TaxDataAggregateRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\Service\AttachmentStorageInterface;
use App\Domain\Service\FileDeleterInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\Service\FileSaverInterface;
use App\Domain\Service\InvoiceRendererInterface;
use App\Infrastructure\Auth\JWTDecoder;
use App\Infrastructure\Auth\JWTGenerator;
use App\Infrastructure\Auth\JWTRefreshTokenGenerator;
use App\Infrastructure\Repository\MysqlAccountRepository;
use App\Infrastructure\Repository\MysqlAttachmentRepository;
use App\Infrastructure\Repository\MysqlBusinessRepository;
use App\Infrastructure\Repository\MysqlInvoiceRepository;
use App\Infrastructure\Repository\MysqlTaxDataAggregateRepository;
use App\Infrastructure\Repository\MysqlTransactionRepository;
use App\Infrastructure\Repository\MysqlUserRepository;
use App\Infrastructure\Service\DompdfInvoiceRenderer;
use App\Infrastructure\Service\LocalAttachmentStorage;
use App\Infrastructure\Service\LocalFileDeleter;
use App\Infrastructure\Service\LocalFileReader;
use App\Infrastructure\Service\LocalFileSaver;
use App\Infrastructure\Service\MysqlUnitOfWork;
use App\Infrastructure\Service\RedisEventPublisher;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;

return [
    AccountRepositoryInterface::class => DI\get(MysqlAccountRepository::class),
    AttachmentRepositoryInterface::class => DI\get(MysqlAttachmentRepository::class),
    AttachmentStorageInterface::class => DI\get(LocalAttachmentStorage::class),
    AuthTokenDecoderInterface::class => DI\get(JWTDecoder::class),
    AuthTokenGeneratorInterface::class => DI\get(JWTGenerator::class),
    BusinessRepositoryInterface::class => DI\get(MysqlBusinessRepository::class),
    EventPublisherInterface::class => DI\get(RedisEventPublisher::class),
    FileDeleterInterface::class => DI\get(LocalFileDeleter::class),
    FileReaderInterface::class => DI\get(LocalFileReader::class),
    FileSaverInterface::class => DI\get(LocalFileSaver::class),
    InvoiceRepositoryInterface::class => DI\get(MysqlInvoiceRepository::class),
    InvoiceRendererInterface::class => DI\get(DompdfInvoiceRenderer::class),
    MessageBusInterface::class => DI\get(MessageBus::class),
    RefreshTokenGeneratorInterface::class => DI\get(JWTRefreshTokenGenerator::class),
    TaxDataAggregateRepositoryInterface::class => DI\get(MysqlTaxDataAggregateRepository::class),
    TransactionRepositoryInterface::class => DI\get(MysqlTransactionRepository::class),
    UnitOfWorkInterface::class => DI\get(MysqlUnitOfWork::class),
    UserRepositoryInterface::class => DI\get(MysqlUserRepository::class),
];
