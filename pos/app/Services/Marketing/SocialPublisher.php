<?php

namespace App\Services\Marketing;

interface SocialPublisher
{
    public function name(): string;

    /** Platforms this publisher connects in one sign-in. */
    public function platforms(): array;

    public function authUrl(string $state, string $redirect): string;

    /** @return array<string, array{account_id:string, account_name:string, access:string, refresh:?string, expires_in:?int}> keyed by platform */
    public function exchange(string $code, string $redirect): array;

    /** @return array{ok:bool, id:?string, error:?string} */
    public function publish(string $platform, object $connection, string $caption, ?string $mediaUrl, ?string $mediaKind): array;
}
