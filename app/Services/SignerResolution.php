<?php

namespace App\Services;

final readonly class SignerResolution
{
    public function __construct(
        public ?string $nama,
        public ?string $nip,
        public ?string $reason = null
    ) {
    }

    public function isReady(): bool
    {
        return $this->reason === null
            && filled($this->nama)
            && filled($this->nip);
    }
}
