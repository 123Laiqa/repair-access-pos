<?php

// The project's Composer loader runs first. Only spreadsheet packages and
// this release's new application classes can use this fallback.
$appRoot = dirname(__DIR__, 2);
$stockClasses = [
    'App\\Http\\Controllers\\RaStockFileController' => 'app/Http/Controllers/RaStockFileController.php',
    'App\\Http\\Controllers\\RaRecordFilesController' => 'app/Http/Controllers/RaRecordFilesController.php',
    'App\\Support\\RaStockSpreadsheet' => 'app/Support/RaStockSpreadsheet.php',
    'App\\Support\\RaSpreadsheetFormActions' => 'app/Support/RaSpreadsheetFormActions.php',
];
spl_autoload_register(static function (string $class) use ($appRoot, $stockClasses): void {
    if (isset($stockClasses[$class])) {
        require_once $appRoot.'/'.$stockClasses[$class];
        return;
    }
    foreach (['PhpOffice\\PhpSpreadsheet\\','PhpOffice\\WMF\\','ZipStream\\','Matrix\\','Complex\\','Composer\\Pcre\\','Psr\\SimpleCache\\'] as $prefix) {
        if (str_starts_with($class,$prefix)) {
            static $stockLoader;
            if (!is_file(__DIR__.'/vendor/autoload.php')) return; // the project's own copy is in use
            $stockLoader ??= require __DIR__.'/vendor/autoload.php';
            $stockLoader->loadClass($class);
            return;
        }
    }
}, true, false);
