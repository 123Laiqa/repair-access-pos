<?php

namespace App\Services\AgentPro;

/**
 * Small human sounds in Eva's voice calls (owner, 30 Dec 2026). Google's Live voice has no setting or tag for them, so they are
 * asked for in words, in resources/eva/expressions.md, and only a real call shows how she sounds.
 */
final class EvaExpressions
{
    /** The call's settings with the guide added, where switched on. No shop means the owner's training call. */
    public static function add(array $setup, ?int $shop = null): array
    {
        $shops = trim((string) config('ra_eva_expressions.shops'));
        if ($shop === null ? $shops !== '' && $shops !== '0' : EvaVoice::named($shops, $shop)) {
            $setup['systemInstruction']['parts'][0]['text'] .= "\n\n".trim((string) file_get_contents(resource_path('eva/expressions.md')));
        }
        return $setup;
    }
}
