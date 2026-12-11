<?php

namespace App\Services;

/** A stock draft or an apply was refused. Nothing was changed. */
class RaStockDraftRejected extends \RuntimeException
{
    /** @param list<array{line:int,sku:string,branch:string,reason:string}> $issues */
    public function __construct(string $message, public readonly array $issues = [], public readonly ?int $existingDraftId = null)
    {
        parent::__construct($message);
    }
}
