<?php

// "Scan with camera" buttons on barcode/IMEI fields for phones and tablets. Off by default. Runs in the browser only.
return [
    'enabled' => (bool) env('RA_CAMERA_SCAN', false),
];
