<?php

namespace App\Modules\Identity\Exceptions;

use RuntimeException;

class GuardianMatchException extends RuntimeException
{
    public function __construct(
        private readonly int $matchId,
        private readonly string $matchName,
        private readonly ?string $matchPhone,
        private readonly ?string $matchEmail,
    ) {
        parent::__construct('A guardian with this phone or email already exists.');
    }

    public function getMatchId(): int
    {
        return $this->matchId;
    }

    public function getMatchName(): string
    {
        return $this->matchName;
    }

    /** Masked phone for display, e.g. +255 7** *** 678 */
    public function getMaskedPhone(): ?string
    {
        if ($this->matchPhone === null) {
            return null;
        }

        return preg_replace('/(\+\d{3}\s?\d)(\d+)(\d{3})/', '$1'.str_repeat('*', strlen($this->matchPhone) - 7).'$3', $this->matchPhone);
    }

    /** Masked email for display, e.g. a***@example.com */
    public function getMaskedEmail(): ?string
    {
        if ($this->matchEmail === null) {
            return null;
        }

        [$local, $domain] = explode('@', $this->matchEmail, 2);

        return substr($local, 0, 1).str_repeat('*', max(1, strlen($local) - 1)).'@'.$domain;
    }
}
