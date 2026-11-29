<?php

namespace App\Controller\Lead;

use App\Demo\Deployment;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AddController extends AbstractController
{
    #[Route(
        path: '/lead/add',
        name: 'Регистрация заявки на разворот демо сайта kontur-cms',
        methods: 'POST',
    )]
    public function index(Deployment $deployment, LoggerInterface $logger): JsonResponse
    {
        try {
            $site = $deployment->create();
        } catch (\Throwable $exception) {
            $logger->error('Could not deploy the KonturCMS demo.', ['exception' => $exception]);

            return $this->json(['message' => 'Demo deployment failed.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (null === $site) {
            return $this->json(['message' => 'All demo domains are in use.'], Response::HTTP_CONFLICT);
        }

        return $this->json($site, Response::HTTP_CREATED);
    }
}
