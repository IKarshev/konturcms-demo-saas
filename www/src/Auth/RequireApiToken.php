<?php

namespace App\Auth;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpFoundation\JsonResponse;

final readonly class RequireApiToken
{
    public function __construct(private ApiToken $tokens) {}

    #[AsEventListener(event: 'kernel.request', priority: 8)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || 'lead_add' !== $event->getRequest()->attributes->get('_route')) {
            return;
        }
        $header = $event->getRequest()->headers->get('Authorization', '');
        try {
            if (!preg_match('/^Bearer ([^\s]+)$/iD', $header, $matches)) {
                throw new \UnexpectedValueException('Missing Bearer token.');
            }
            $this->tokens->validate($matches[1]);
        } catch (\Throwable) {
            $event->setResponse(new JsonResponse(['message' => 'Требуется действующий Bearer-токен.'], 401, ['WWW-Authenticate' => 'Bearer']));
        }
    }
}
