<?php

namespace Corecave\Zatca\Commands\Concerns;

use Corecave\Zatca\OwnerContext;
use InvalidArgumentException;

/**
 * The `--owner=` option of a command, for an application that keeps several
 * VAT-registered companies in one database. Without it the command works on the
 * application's only owner, as it always did.
 */
trait WorksAsOwner
{
    protected function useOwnerOption(): OwnerContext
    {
        $owner = app(OwnerContext::class);
        $option = $this->option('owner');

        if ($option !== null && $option !== '') {
            if (! ctype_digit((string) $option)) {
                throw new InvalidArgumentException("The --owner option must be a whole number, got [{$option}].");
            }

            $owner->set((int) $option);
        }

        return $owner;
    }
}
