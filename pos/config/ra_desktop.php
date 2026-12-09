<?php

/*
 * Desktop POS installers. A download is offered only when every field below is set for that system and the build
 * is marked as signed. Until then the header shows "coming soon". Values come from the release process, never the UI.
 */
$build = fn (string $os) => [
    'url' => env("RA_DESKTOP_{$os}_URL"),
    'version' => env("RA_DESKTOP_{$os}_VERSION"),
    'sha256' => env("RA_DESKTOP_{$os}_SHA256"),
    'signed' => (bool) env("RA_DESKTOP_{$os}_SIGNED", false),
    'released_at' => env("RA_DESKTOP_{$os}_RELEASED_AT"),
];

return [
    'builds' => [
        'windows' => $build('WINDOWS'),
        'macos' => $build('MACOS'),
    ],
];
