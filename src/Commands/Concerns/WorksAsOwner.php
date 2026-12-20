<?php

namespace Corecave\Zatca\Commands\Concerns;

use Corecave\Zatca\OwnerContext;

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
            $owner->set((int) $option);
        }

        return $owner;
    }
}
