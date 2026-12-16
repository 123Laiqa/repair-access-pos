<?php

namespace App\Services\Marketing;

interface DesignProvider
{
    public function name(): string;

    /**
     * Starts (or finishes) a design. @return array{status:string, provider_job_id:?string, bytes:?string, mime:?string, error:?string}
     * status is done, running or failed.
     */
    public function start(object $job): array;

    /** Checks a running job. Same shape as start(). */
    public function poll(object $job): array;
}
