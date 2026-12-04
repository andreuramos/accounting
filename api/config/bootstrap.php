<?php

require_once './vendor/autoload.php';

use App\Domain\Exception\InvalidCredentialsException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Infrastructure\ContainerFactory;
use App\Infrastructure\Environment;
use App\Infrastructure\ErrorResponseFactory;
use App\Infrastructure\PhpErrorHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

ini_set('display_errors', '0');
PhpErrorHandler::register();

$routes = require('routes.php');

$request = Request::createFromGlobals();

$context = new RequestContext();
$context->fromRequest($request);
$matcher  = new UrlMatcher($routes, $context);

$container = ContainerFactory::create();

try {
    $parameters = $matcher->match($context->getPathInfo());
    $request->attributes->add($parameters);
    $controller = $container->get($parameters['controller']);
    $response = $controller($request);
} catch (RouteNotFoundException | ResourceNotFoundException $exception) {
    $response = new Response("APP ERROR: Not found " . $exception->getMessage(), Response::HTTP_NOT_FOUND);
} catch (MethodNotAllowedException $exception) {
    $response = new Response("APP ERROR: Method not allowed", Response::HTTP_METHOD_NOT_ALLOWED, [
        'Allow' => implode(', ', $exception->getAllowedMethods()),
    ]);
} catch (InvalidCredentialsException $exception) {
    $response = new Response("APP ERROR: Unauthorized ", Response::HTTP_UNAUTHORIZED);
} catch (MissingMandatoryParameterException $exception) {
    $response = new Response($exception->getMessage(), Response::HTTP_BAD_REQUEST);
} catch (Throwable $exception) {
    $response = (new ErrorResponseFactory(Environment::current()))->fromThrowable($exception);
}

$response->send();
