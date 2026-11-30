<?php

namespace App\Message;

use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class LeadIdStamp implements StampInterface
{
    public function __construct(public int $id)
    {
    }
}
