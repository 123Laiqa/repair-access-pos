<?php

namespace App\Services\Verification;

interface BusinessVerifier
{
    public function name(): string;

    /**
     * @param array{shop_name:string, company_number:?string, postcode:?string} $input
     * @return array{status:string, reference:?string, checks:array<int,string>}  status: verified, failed or needs_review
     */
    public function verify(array $input): array;
}
