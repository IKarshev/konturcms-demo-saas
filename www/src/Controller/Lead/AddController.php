<?php

namespace App\Controller\Lead;

use App\Entity\Lead;
use App\Lead\Input;
use App\Lead\Bitrix24;
use App\Message\ProvisionDemo;
use App\Message\LeadIdStamp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class AddController extends AbstractController
{
    #[Route('/lead/add', name: 'lead_add', methods: ['POST'], format: 'json')]
    public function index(
        #[MapRequestPayload(acceptFormat: 'json')] Input $input,
        EntityManagerInterface $manager,
        MessageBusInterface $bus,
        Bitrix24 $bitrix24,
    ): JsonResponse {
        $manager->wrapInTransaction(function () use ($manager, $bus, $input, $bitrix24): void {
            $lead = new Lead($input);
            $manager->persist($lead);
            $manager->flush();
            $lead->recordBitrix24Deal($bitrix24->send($input, $lead->getId()));
            $bus->dispatch(new ProvisionDemo($input->email), [new LeadIdStamp($lead->getId())]);
        });

        return $this->json(['message' => 'Заявка добавлена в очередь.']);
    }
}
