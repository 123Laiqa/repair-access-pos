<?php

/*
 * Shared device catalogue, December 2026 (Dot's 17 Dec brief).
 *
 * Released devices only: no rumoured or unreleased models. Loading this list creates DRAFT master
 * catalogue entries (published = false). A Super Admin checks each model's storage and colours
 * against the maker's own specification page, marks it checked and publishes it. Shops see a model
 * only after that. Colours are left empty where they were not confirmed when this list was written:
 * add them while checking. No pictures are included: add rights-cleared pictures with their credit
 * in the master catalogue gallery.
 *
 * Shape: [type, brand, series|null, model, release year, storage options (GB), colours]
 */

$tb = 1024; // 1 TB in GB
$rows = [];
$add = function (string $type, string $brand, ?string $series, string $model, int $year, array $storage, array $colours = []) use (&$rows) {
    $rows[] = [$type, $brand, $series, $model, $year, $storage, $colours];
};

// Apple iPhone
$add('Mobile Phones', 'Apple', null, 'iPhone 11', 2019, [64, 128, 256], ['Black', 'White', 'Green', 'Yellow', 'Purple', '(PRODUCT)RED']);
$add('Mobile Phones', 'Apple', null, 'iPhone 11 Pro', 2019, [64, 256, 512], ['Midnight Green', 'Space Grey', 'Silver', 'Gold']);
$add('Mobile Phones', 'Apple', null, 'iPhone 11 Pro Max', 2019, [64, 256, 512], ['Midnight Green', 'Space Grey', 'Silver', 'Gold']);
$add('Mobile Phones', 'Apple', null, 'iPhone SE (2nd generation)', 2020, [64, 128, 256], ['Black', 'White', '(PRODUCT)RED']);
$add('Mobile Phones', 'Apple', null, 'iPhone 12 mini', 2020, [64, 128, 256], ['Black', 'White', '(PRODUCT)RED', 'Green', 'Blue', 'Purple']);
$add('Mobile Phones', 'Apple', null, 'iPhone 12', 2020, [64, 128, 256], ['Black', 'White', '(PRODUCT)RED', 'Green', 'Blue', 'Purple']);
$add('Mobile Phones', 'Apple', null, 'iPhone 12 Pro', 2020, [128, 256, 512], ['Graphite', 'Silver', 'Gold', 'Pacific Blue']);
$add('Mobile Phones', 'Apple', null, 'iPhone 12 Pro Max', 2020, [128, 256, 512], ['Graphite', 'Silver', 'Gold', 'Pacific Blue']);
$add('Mobile Phones', 'Apple', null, 'iPhone 13 mini', 2021, [128, 256, 512], ['Midnight', 'Starlight', '(PRODUCT)RED', 'Blue', 'Pink', 'Green']);
$add('Mobile Phones', 'Apple', null, 'iPhone 13', 2021, [128, 256, 512], ['Midnight', 'Starlight', '(PRODUCT)RED', 'Blue', 'Pink', 'Green']);
$add('Mobile Phones', 'Apple', null, 'iPhone 13 Pro', 2021, [128, 256, 512, $tb], ['Graphite', 'Gold', 'Silver', 'Sierra Blue', 'Alpine Green']);
$add('Mobile Phones', 'Apple', null, 'iPhone 13 Pro Max', 2021, [128, 256, 512, $tb], ['Graphite', 'Gold', 'Silver', 'Sierra Blue', 'Alpine Green']);
$add('Mobile Phones', 'Apple', null, 'iPhone SE (3rd generation)', 2022, [64, 128, 256], ['Midnight', 'Starlight', '(PRODUCT)RED']);
$add('Mobile Phones', 'Apple', null, 'iPhone 14', 2022, [128, 256, 512], ['Midnight', 'Starlight', '(PRODUCT)RED', 'Blue', 'Purple', 'Yellow']);
$add('Mobile Phones', 'Apple', null, 'iPhone 14 Plus', 2022, [128, 256, 512], ['Midnight', 'Starlight', '(PRODUCT)RED', 'Blue', 'Purple', 'Yellow']);
$add('Mobile Phones', 'Apple', null, 'iPhone 14 Pro', 2022, [128, 256, 512, $tb], ['Space Black', 'Silver', 'Gold', 'Deep Purple']);
$add('Mobile Phones', 'Apple', null, 'iPhone 14 Pro Max', 2022, [128, 256, 512, $tb], ['Space Black', 'Silver', 'Gold', 'Deep Purple']);
$add('Mobile Phones', 'Apple', null, 'iPhone 15', 2023, [128, 256, 512], ['Black', 'Blue', 'Green', 'Yellow', 'Pink']);
$add('Mobile Phones', 'Apple', null, 'iPhone 15 Plus', 2023, [128, 256, 512], ['Black', 'Blue', 'Green', 'Yellow', 'Pink']);
$add('Mobile Phones', 'Apple', null, 'iPhone 15 Pro', 2023, [128, 256, 512, $tb], ['Black Titanium', 'White Titanium', 'Blue Titanium', 'Natural Titanium']);
$add('Mobile Phones', 'Apple', null, 'iPhone 15 Pro Max', 2023, [256, 512, $tb], ['Black Titanium', 'White Titanium', 'Blue Titanium', 'Natural Titanium']);
$add('Mobile Phones', 'Apple', null, 'iPhone 16', 2024, [128, 256, 512], ['Black', 'White', 'Pink', 'Teal', 'Ultramarine']);
$add('Mobile Phones', 'Apple', null, 'iPhone 16 Plus', 2024, [128, 256, 512], ['Black', 'White', 'Pink', 'Teal', 'Ultramarine']);
$add('Mobile Phones', 'Apple', null, 'iPhone 16 Pro', 2024, [128, 256, 512, $tb], ['Black Titanium', 'White Titanium', 'Natural Titanium', 'Desert Titanium']);
$add('Mobile Phones', 'Apple', null, 'iPhone 16 Pro Max', 2024, [256, 512, $tb], ['Black Titanium', 'White Titanium', 'Natural Titanium', 'Desert Titanium']);
$add('Mobile Phones', 'Apple', null, 'iPhone 16e', 2025, [128, 256, 512], ['Black', 'White']);
$add('Mobile Phones', 'Apple', null, 'iPhone 17', 2025, [256, 512]);
$add('Mobile Phones', 'Apple', null, 'iPhone Air', 2025, [256, 512, $tb]);
$add('Mobile Phones', 'Apple', null, 'iPhone 17 Pro', 2025, [256, 512, $tb]);
$add('Mobile Phones', 'Apple', null, 'iPhone 17 Pro Max', 2025, [256, 512, $tb, 2 * $tb]);

// Samsung Galaxy S
foreach ([
    ['Galaxy S21', 2021, [128, 256]], ['Galaxy S21+', 2021, [128, 256]], ['Galaxy S21 Ultra', 2021, [128, 256, 512]], ['Galaxy S21 FE', 2022, [128, 256]],
    ['Galaxy S22', 2022, [128, 256]], ['Galaxy S22+', 2022, [128, 256]], ['Galaxy S22 Ultra', 2022, [128, 256, 512, $tb]],
    ['Galaxy S23', 2023, [128, 256]], ['Galaxy S23+', 2023, [256, 512]], ['Galaxy S23 Ultra', 2023, [256, 512, $tb]], ['Galaxy S23 FE', 2023, [128, 256]],
    ['Galaxy S24', 2024, [128, 256]], ['Galaxy S24+', 2024, [256, 512]], ['Galaxy S24 Ultra', 2024, [256, 512, $tb]], ['Galaxy S24 FE', 2024, [128, 256, 512]],
    ['Galaxy S25', 2025, [128, 256, 512]], ['Galaxy S25+', 2025, [256, 512]], ['Galaxy S25 Ultra', 2025, [256, 512, $tb]], ['Galaxy S25 Edge', 2025, [256, 512]], ['Galaxy S25 FE', 2025, [128, 256, 512]],
] as [$m, $y, $s]) $add('Mobile Phones', 'Samsung', 'Galaxy S Series', $m, $y, $s);

// Samsung Galaxy A
foreach ([
    ['Galaxy A14', 2023, [64, 128]], ['Galaxy A34 5G', 2023, [128, 256]], ['Galaxy A54 5G', 2023, [128, 256]],
    ['Galaxy A15', 2024, [128]], ['Galaxy A25 5G', 2024, [128, 256]], ['Galaxy A35 5G', 2024, [128, 256]], ['Galaxy A55 5G', 2024, [128, 256]],
    ['Galaxy A16', 2024, [128, 256]], ['Galaxy A26 5G', 2025, [128, 256]], ['Galaxy A36 5G', 2025, [128, 256]], ['Galaxy A56 5G', 2025, [128, 256]],
] as [$m, $y, $s]) $add('Mobile Phones', 'Samsung', 'Galaxy A Series', $m, $y, $s);

// Samsung Galaxy Z
foreach ([
    ['Galaxy Z Flip5', 2023, [256, 512]], ['Galaxy Z Fold5', 2023, [256, 512, $tb]],
    ['Galaxy Z Flip6', 2024, [256, 512]], ['Galaxy Z Fold6', 2024, [256, 512, $tb]],
    ['Galaxy Z Flip7', 2025, [256, 512]], ['Galaxy Z Fold7', 2025, [256, 512, $tb]],
] as [$m, $y, $s]) $add('Mobile Phones', 'Samsung', 'Galaxy Z Series', $m, $y, $s);

// Google Pixel
foreach ([
    ['Pixel 6', 2021, [128, 256]], ['Pixel 6 Pro', 2021, [128, 256, 512]], ['Pixel 6a', 2022, [128]],
    ['Pixel 7', 2022, [128, 256]], ['Pixel 7 Pro', 2022, [128, 256, 512]], ['Pixel 7a', 2023, [128]],
    ['Pixel 8', 2023, [128, 256]], ['Pixel 8 Pro', 2023, [128, 256, 512, $tb]], ['Pixel 8a', 2024, [128, 256]],
    ['Pixel 9', 2024, [128, 256]], ['Pixel 9 Pro', 2024, [128, 256, 512, $tb]], ['Pixel 9 Pro XL', 2024, [128, 256, 512, $tb]], ['Pixel 9 Pro Fold', 2024, [256, 512]], ['Pixel 9a', 2025, [128, 256]],
    ['Pixel 10', 2025, [128, 256]], ['Pixel 10 Pro', 2025, [128, 256, 512, $tb]], ['Pixel 10 Pro XL', 2025, [256, 512, $tb]], ['Pixel 10 Pro Fold', 2025, [256, 512, $tb]],
] as [$m, $y, $s]) $add('Mobile Phones', 'Google', null, $m, $y, $s);

// Huawei
foreach ([
    ['P30', 2019, [128]], ['P30 Pro', 2019, [128, 256, 512]], ['Mate 20 Pro', 2018, [128]],
    ['P40', 2020, [128]], ['P40 Pro', 2020, [256]], ['P Smart 2021', 2020, [128]], ['nova 9', 2021, [128]],
] as [$m, $y, $s]) $add('Mobile Phones', 'Huawei', null, $m, $y, $s);

// OnePlus
foreach ([
    ['OnePlus 9', 2021, [128, 256]], ['OnePlus 9 Pro', 2021, [128, 256]], ['OnePlus 10 Pro', 2022, [128, 256]],
    ['OnePlus 11', 2023, [128, 256]], ['OnePlus 12', 2024, [256, 512]], ['OnePlus 12R', 2024, [128, 256]],
    ['OnePlus 13', 2025, [256, 512]], ['OnePlus Nord 3 5G', 2023, [128, 256]],
] as [$m, $y, $s]) $add('Mobile Phones', 'OnePlus', null, $m, $y, $s);

// Apple iPad
foreach ([
    ['iPad (9th generation)', 2021, [64, 256]], ['iPad (10th generation)', 2022, [64, 256]], ['iPad (A16)', 2025, [128, 256, 512]],
    ['iPad Air (5th generation)', 2022, [64, 256]],
    ['iPad Air 11-inch (M2)', 2024, [128, 256, 512, $tb]], ['iPad Air 13-inch (M2)', 2024, [128, 256, 512, $tb]],
    ['iPad Air 11-inch (M3)', 2025, [128, 256, 512, $tb]], ['iPad Air 13-inch (M3)', 2025, [128, 256, 512, $tb]],
    ['iPad Pro 11-inch (M4)', 2024, [256, 512, $tb, 2 * $tb]], ['iPad Pro 13-inch (M4)', 2024, [256, 512, $tb, 2 * $tb]],
    ['iPad mini (6th generation)', 2021, [64, 256]], ['iPad mini (A17 Pro)', 2024, [128, 256, 512]],
] as [$m, $y, $s]) $add('iPads', 'Apple', null, $m, $y, $s);

// Samsung tablets
foreach ([
    ['Galaxy Tab A9', 2023, [64, 128]], ['Galaxy Tab A9+', 2023, [64, 128]],
    ['Galaxy Tab S9', 2023, [128, 256]], ['Galaxy Tab S9+', 2023, [256, 512]], ['Galaxy Tab S9 Ultra', 2023, [256, 512, $tb]], ['Galaxy Tab S9 FE', 2023, [128, 256]],
    ['Galaxy Tab S10+', 2024, [256, 512]], ['Galaxy Tab S10 Ultra', 2024, [256, 512, $tb]],
] as [$m, $y, $s]) $add('Tablets', 'Samsung', null, $m, $y, $s);

return $rows;
