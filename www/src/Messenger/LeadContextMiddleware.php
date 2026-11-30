<?php

namespace App\Messenger;

use App\Message\LeadIdStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandlerArgumentsStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final class LeadContextMiddleware implements MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $lead = $envelope->last(LeadIdStamp::class);
        if ($lead && $envelope->last(ReceivedStamp::class)) {
            $envelope = $envelope->with(new HandlerArgumentsStamp([$lead->id]));
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
