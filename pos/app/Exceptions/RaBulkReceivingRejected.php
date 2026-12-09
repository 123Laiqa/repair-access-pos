<?php

namespace App\Exceptions;

/** Rolls back a bulk goods receipt and carries the per-row problems back to the page. */
class RaBulkReceivingRejected extends \RuntimeException
{
    public function __construct(public array $check)
    {
        parent::__construct('Bulk receipt rejected.');
    }
}
