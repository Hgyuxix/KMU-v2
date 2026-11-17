<?php

namespace App\Services;

use App\Models\User;

final readonly class SignerResolution
{
    public function __construct(
        public ?User $user,
        public ?string $reason = null
    ) {
    }

    public function isReady(): bool
    {
        return $this->user !== null && $this->reason === null;
    }
}
