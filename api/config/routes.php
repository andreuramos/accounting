<?php

require_once './vendor/autoload.php';

use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\Controller\CreateTransactionController;
use App\Infrastructure\Controller\DeleteAccountLogoController;
use App\Infrastructure\Controller\DeleteAttachmentController;
use App\Infrastructure\Controller\EmitInvoiceController;
use App\Infrastructure\Controller\GetAccountController;
use App\Infrastructure\Controller\GetAccountLogoController;
use App\Infrastructure\Controller\GetAttachmentController;
use App\Infrastructure\Controller\GetBusinessController;
use App\Infrastructure\Controller\GetBusinessesController;
use App\Infrastructure\Controller\GetExpenseController;
use App\Infrastructure\Controller\GetIncomeController;
use App\Infrastructure\Controller\GetInvoiceController;
use App\Infrastructure\Controller\GetInvoicePdfController;
use App\Infrastructure\Controller\GetInvoicesController;
use App\Infrastructure\Controller\GetTransactionsController;
use App\Infrastructure\Controller\GetUserController;
use App\Infrastructure\Controller\LoginController;
use App\Infrastructure\Controller\Manual303FormController;
use App\Infrastructure\Controller\ReceiveInvoiceController;
use App\Infrastructure\Controller\RefreshTokenController;
use App\Infrastructure\Controller\RegisterUserController;
use App\Infrastructure\Controller\SetUserTaxDataController;
use App\Infrastructure\Controller\SharedDomainController;
use App\Infrastructure\Controller\StatusCheckController;
use App\Infrastructure\Controller\UpdateAccountController;
use App\Infrastructure\Controller\UpdateBusinessController;
use App\Infrastructure\Controller\UpdateExpenseController;
use App\Infrastructure\Controller\UpdateInvoiceController;
use App\Infrastructure\Controller\UploadAccountLogoController;
use App\Infrastructure\Controller\UploadAttachmentController;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

$routes = [
    [
        'path' => '/account',
        'controller' => GetAccountController::class,
        'method' => 'GET'
    ], [
        'path' => '/account',
        'controller' => UpdateAccountController::class,
        'method' => 'PATCH'
    ], [
        'path' => '/account/logo',
        'controller' => GetAccountLogoController::class,
        'method' => 'GET'
    ], [
        'path' => '/account/logo',
        'controller' => UploadAccountLogoController::class,
        'method' => 'PUT'
    ], [
        'path' => '/account/logo',
        'controller' => DeleteAccountLogoController::class,
        'method' => 'DELETE'
    ], [
        'path' => '/business',
        'controller' => GetBusinessesController::class,
        'method' => 'GET'
    ], [
        'path' => '/business/{id<\d+>}',
        'controller' => GetBusinessController::class,
        'method' => 'GET'
    ], [
        'path' => '/business/{id<\d+>}',
        'controller' => UpdateBusinessController::class,
        'method' => 'PATCH'
    ], [
        'path' => '/domain',
        'controller' => SharedDomainController::class,
        'method' => 'GET'
    ], [
        'path' => '/expense',
        'controller' => GetTransactionsController::class,
        'method' => 'GET',
        'defaults' => ['direction' => TransactionDirection::Expense->value],
    ], [
        'path' => '/expense',
        'controller' => CreateTransactionController::class,
        'method' => 'POST',
        'defaults' => ['direction' => TransactionDirection::Expense->value],
    ], [
        'path' => '/expense/{id<\d+>}',
        'controller' => GetExpenseController::class,
        'method' => 'GET',
    ], [
        'path' => '/expense/{id<\d+>}',
        'controller' => UpdateExpenseController::class,
        'method' => 'PATCH',
    ], [
        'path' => '/expense/{id<\d+>}/attachment',
        'controller' => UploadAttachmentController::class,
        'method' => 'POST',
        'defaults' => ['direction' => TransactionDirection::Expense->value],
    ], [
        'path' => '/expense/{id<\d+>}/attachment/{attachmentId<\d+>}',
        'controller' => GetAttachmentController::class,
        'method' => 'GET',
        'defaults' => ['direction' => TransactionDirection::Expense->value],
    ], [
        'path' => '/expense/{id<\d+>}/attachment/{attachmentId<\d+>}',
        'controller' => DeleteAttachmentController::class,
        'method' => 'DELETE',
        'defaults' => ['direction' => TransactionDirection::Expense->value],
    ], [
        'path' => '/form/303',
        'controller' => Manual303FormController::class,
        'method' => 'POST',
    ], [
        'path' => '/income',
        'controller' => GetTransactionsController::class,
        'method' => 'GET',
        'defaults' => ['direction' => TransactionDirection::Income->value],
    ], [
        'path' => '/income',
        'controller' => CreateTransactionController::class,
        'method' => 'POST',
        'defaults' => ['direction' => TransactionDirection::Income->value],
    ], [
        'path' => '/income/{id<\d+>}',
        'controller' => GetIncomeController::class,
        'method' => 'GET',
    ], [
        'path' => '/invoice',
        'controller' => GetInvoicesController::class,
        'method' => 'GET',
    ], [
        'path' => '/invoice',
        'controller' => EmitInvoiceController::class,
        'method' => 'POST',
    ], [
        'path' => '/invoice/{number}',
        'controller' => GetInvoiceController::class,
        'method' => 'GET',
    ], [
        'path' => '/invoice/{number}',
        'controller' => UpdateInvoiceController::class,
        'method' => 'PATCH',
    ], [
        'path' => '/invoice/{number}/pdf',
        'controller' => GetInvoicePdfController::class,
        'method' => 'GET',
    ],[
        'path' => '/invoice/receive',
        'controller' => ReceiveInvoiceController::class,
        'method' => 'POST',
    ], [
        'path' => '/login',
        'controller' => LoginController::class,
        'method' => 'POST',
    ], [
        'path' => '/refresh',
        'controller' => RefreshTokenController::class,
        'method' => 'POST',
    ], [
        'path' => '/user',
        'controller' => RegisterUserController::class,
        'method' => 'POST',
    ], [
        'path' => '/user',
        'controller' => GetUserController::class,
        'method' => 'GET',
    ], [
        'path' => '/status',
        'controller' => StatusCheckController::class,
        'method' => 'GET'
    ], [
        'path' => '/user/tax_data',
        'controller' => SetUserTaxDataController::class,
        'method' => 'POST'
    ],
];

$routesCollection = new RouteCollection();

foreach ($routes as $route) {
    $name = $route['path'] . '_' . $route['method'];
    $routesCollection->add($name, (new Route(
        $route['path'], ['controller' => $route['controller'], ...($route['defaults'] ?? [])]
    ))->setMethods($route['method']));
}

return $routesCollection;
