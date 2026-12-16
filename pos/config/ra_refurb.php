<?php

// Refurbishment and grading of bought-in devices. Off by default.
return [
    'enabled' => (bool) env('RA_REFURB', false),
    'grades' => [
        'A' => 'Grade A: like new, no visible marks',
        'B' => 'Grade B: light signs of use',
        'C' => 'Grade C: visible wear, fully working',
        'D' => 'Grade D: heavy wear or a known fault (sold as described)',
    ],
    'checks' => [
        'power' => 'Powers on and charges',
        'display' => 'Display and touch',
        'battery' => 'Battery health checked',
        'cameras' => 'Cameras',
        'audio' => 'Speakers and microphones',
        'buttons' => 'Buttons and sensors',
        'network' => 'SIM, Wi-Fi and Bluetooth',
        'biometrics' => 'Face ID / fingerprint',
        'locks' => 'No activation lock, MDM or account lock',
        'blacklist' => 'IMEI not blacklisted',
    ],
];
