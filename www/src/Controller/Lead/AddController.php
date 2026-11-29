<?php

namespace App\Controller\Lead;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class AddController extends AbstractController
{
    #[Route(
        path: '/lead/add',
        name: 'Регистрация заявки на разворот демо сайта kontur-cms',
        methods: 'POST',
    )]
    public function index(): JsonResponse
    {
        return $this->json([
            'message' => 'Welcome to your new controller!',
            'path' => 'src/Controller/CreateDemoAppController.php',
        ]);
    }
}
