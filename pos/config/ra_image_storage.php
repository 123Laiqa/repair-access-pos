<?php

// Product image storage on ImageKit (Taswar, 19 Dec): one Repair Access ImageKit account, a folder per shop, so cPanel
// storage is not filled with photos. Off by default. Keys are entered in Super Admin → Image storage (stored encrypted).
return [
    'enabled' => (bool) env('RA_IMAGE_STORAGE', false),
    // Optional paid add-on (price in Commercial settings, £2 a month to start). Off: storage is free for every shop.
    // Charging is not wired to billing; it needs Taswar's yes and the billing step before any shop pays.
    'addon_enabled' => (bool) env('RA_IMAGE_STORAGE_ADDON', false),
    'upload_url' => 'https://upload.imagekit.io/api/v1/files/upload',
    'api_url' => 'https://api.imagekit.io/v1',
    'root_folder' => '/repair-access',
    'max_bytes' => 5 * 1024 * 1024,
    'max_per_product' => 8,
    'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    // Google Picker (Import photos from Drive): a browser API key and the Google Cloud project number.
    'picker_api_key' => env('GOOGLE_PICKER_API_KEY'),
    'picker_app_id' => env('GOOGLE_CLOUD_PROJECT_NUMBER'),
];
