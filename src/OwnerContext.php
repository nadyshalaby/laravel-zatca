<?php

namespace Corecave\Zatca;

/**
 * Whose certificate, invoice counter and hash chain the package is working on.
 *
 * ZATCA issues a certificate per VAT number and expects each one to keep its own invoice
 * counter (ICV) and its own previous-invoice hash. An application that keeps several
 * VAT-registered companies in one database names the company before every call:
 *
 *     Zatca::forOwner($company->id)->process($invoice);
 *
 * An application with one company never names an owner: its rows keep a null `owner_id`,
 * and a null owner reads and writes exactly those rows.
 */
class OwnerContext
{
    protected ?int $ownerId = null;

    public function set(?int $ownerId): void
    {
        $this->ownerId = $ownerId;
    }

    public function id(): ?int
    {
        return $this->ownerId;
    }

    /**
     * Run the callback as another owner, then return to the one that was set before.
     */
    public function runAs(?int $ownerId, callable $callback): mixed
    {
        $previous = $this->ownerId;
        $this->ownerId = $ownerId;

        try {
            return $callback();
        } finally {
            $this->ownerId = $previous;
        }
    }

    /**
     * The owner's own folder under a shared one, so two owners never share a key file.
     */
    public function path(string $basePath): string
    {
        if ($this->ownerId === null) {
            return $basePath;
        }

        return "{$basePath}/owners/{$this->ownerId}";
    }
}
