<?php
/** W69 targeted buyer approved-image presentation, read-only display patch. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$base = dirname(__DIR__);
$view = $base.'/resources/views/ra/wholesale/w67-product-details.blade.php';
if (!is_file($view)) { fwrite(STDERR, "ERROR: run from Laravel project root and check view exists.\n"); exit(2); }
$old = file_get_contents($view);
if (strpos($old, 'W69 approved image display') !== false) { echo "W69 already installed; no change.\n"; exit(0); }
$needle = <<<'BLADE'
@if($w68imageId)<img src="{{route('ra.wholesale.images.file',$w68imageId)}}" alt="Approved supplier product image for {{ $product->name }}" style="width:84px;height:84px;flex-shrink:0;object-fit:contain;border:1px solid #dbeafe;border-radius:12px">@else
BLADE;
$replace = <<<'BLADE'
@if($w68imageId)<a href="{{ route('ra.wholesale.images.file', $w68imageId) }}" target="_blank" rel="noopener noreferrer" aria-label="Open approved product image" title="View approved product image"><img src="{{ route('ra.wholesale.images.file', $w68imageId) }}" alt="Admin-approved supplier image for {{ $product->name }}" loading="lazy" style="width:150px;height:150px;max-width:40vw;flex-shrink:0;object-fit:contain;border:1px solid #dbeafe;border-radius:12px"></a>@else
BLADE;
$disclaimerOld = '<h3>VAT &amp; images</h3><p style="color:#64748b">VAT rate, VAT-inclusive price and product image have not been verified. No VAT amount is calculated or implied.</p>';
$disclaimerNew = <<<'BLADE'
<h3>VAT &amp; product image</h3>
{{-- W69 approved image display: moderation is not authenticity/quality certification. --}}
@if($w68imageId)
<p style="color:#64748b">This supplier image was approved for display by a Superadmin. Approval does not independently certify the product, condition, ownership or image accuracy.</p>
@else
<p style="color:#64748b">No approved supplier image is currently available for this listing.</p>
@endif
<p style="color:#64748b">VAT rate and VAT-inclusive price are not yet verified. No VAT amount is calculated or implied.</p>
BLADE;
if (substr_count($old,$needle)!==1 || substr_count($old,$disclaimerOld)!==1) {
  fwrite(STDERR, "GUARD STOP: buyer details template differs; no changes. Ask for current Blade file.\n"); exit(3);
}
$new = str_replace([$needle,$disclaimerOld],[$replace,$disclaimerNew],$old);
$backup = $view.'.w69-backup-'.date('Ymd-His');
if (!copy($view,$backup)) { fwrite(STDERR,"ERROR: backup failed; no changes.\n"); exit(4); }
if (file_put_contents($view,$new,LOCK_EX)===false) { copy($backup,$view); fwrite(STDERR,"ERROR writing file; restored backup.\n"); exit(5); }
echo "W69 installed; backup: ".$backup."\n";
echo "No database changes, orders, stock or payments touched.\n";
$artisan=$base.'/artisan';
if (is_file($artisan)) {
  chdir($base);
  passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($artisan).' view:clear 2>&1',$status);
  echo "Blade compiled views cleared; status=".$status."\n";
}
echo "NEXT: Buyer Owner > /pos/wholesale/marketplace > Samsung > View details; confirm approved image + accurate VAT text.\n";
