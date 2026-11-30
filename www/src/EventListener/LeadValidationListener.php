<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsEventListener]
final class LeadValidationListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if ('lead_add' !== $event->getRequest()->attributes->get('_route') || !$error instanceof HttpExceptionInterface) {
            return;
        }
        $status = $error->getStatusCode();
        if (!in_array($status, [400, 415, 422], true)) {
            return;
        }
        $errors = [];
        if ($error->getPrevious() instanceof ValidationFailedException) {
            foreach ($error->getPrevious()->getViolations() as $violation) {
                $errors[] = ['field' => $violation->getPropertyPath(), 'message' => $violation->getConstraint() ? $violation->getMessage() : 'Ожидается строка.'];
            }
        }
        $event->setResponse(new JsonResponse(['errors' => $errors ?: [['field' => 'body', 'message' => 'Передайте объект JSON с данными заявки.']]], $status));
    }
}
