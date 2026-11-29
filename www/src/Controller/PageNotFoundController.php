<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ErrorController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class PageNotFoundController extends AbstractController
{
    public function __construct(
        #[Autowire(service: 'error_controller')]
        private readonly ErrorController $defaultController,
    ) {
    }

    #[Route('/', name: 'homepage', methods: ['GET'])]
    public function homepage(): never
    {
        throw new NotFoundHttpException();
    }

    public function index(\Throwable $exception): Response
    {
        if (!$exception instanceof HttpExceptionInterface || Response::HTTP_NOT_FOUND !== $exception->getStatusCode()) {
            return ($this->defaultController)($exception);
        }

        return new JsonResponse([
            'message' => '404 Not Found',
        ], Response::HTTP_NOT_FOUND, $exception->getHeaders());
    }
}
