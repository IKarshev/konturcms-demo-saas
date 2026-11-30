<?php

namespace App\Message;

final readonly class ProvisionDemo
{
    public function __construct(public string $email)
    {
    }
}
