<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Labels</title>
<style>
@page{size:{{ $layout['page'] }};margin:0}
*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif}
.sheet{padding:{{ $layout['top'] }}mm 0 0 {{ $layout['left'] }}mm;display:grid;grid-template-columns:repeat({{ $layout['cols'] }},{{ $layout['w'] }}mm);
grid-auto-rows:{{ $layout['h'] }}mm;column-gap:{{ $layout['gapx'] }}mm;row-gap:{{ $layout['gapy'] }}mm;page-break-after:always}
.l{overflow:hidden;padding:1.2mm 1.5mm;display:flex;flex-direction:column;justify-content:space-between}
.t{font-size:{{ $layout['h'] > 30 ? '11pt' : '7pt' }};font-weight:bold;line-height:1.1;max-height:2.3em;overflow:hidden}
.s{font-size:{{ $layout['h'] > 30 ? '8pt' : '6pt' }};display:flex;justify-content:space-between}.p{font-weight:bold;font-size:{{ $layout['h'] > 30 ? '16pt' : '8pt' }}}
.bc{width:100%;height:{{ $layout['h'] > 30 ? '12mm' : '7mm' }};fill:#000}.c{font-size:6pt;text-align:center;letter-spacing:.5px}
.noprint{padding:10px;font-family:system-ui}@media print{.noprint{display:none}}
</style></head><body>
<div class="noprint">@if(!empty($test))<strong>Test page with sample labels.</strong> Check the line below measures 50 mm on paper:<div style="width:50mm;height:2mm;background:#000;margin:4px 0"></div>@endif{{ count(array_filter($labels)) }} labels · {{ $layout['name'] }} · <button onclick="window.print()">Print</button>@if(config('ra_desktop_devices.printing')) <button id="ra-till-labels" hidden onclick="window.raTill.printLabels().then(function (r) { if (r === 'no_printer') alert('Choose a label printer in Till › Printers and cash drawer.'); })">Print on this till's label printer</button><script>if (window.raTill) document.getElementById('ra-till-labels').hidden = false;</script>@endif Set the printer's scale to 100% (actual size).</div>
@foreach(array_chunk($labels, $layout['cols'] * $layout['rows']) as $page)
<div class="sheet">@foreach($page as $l)<div class="l">@if($l)
<div class="t">{{ $l['title'] }}</div><div class="s"><span>{{ $l['line'] }}</span>@if($l['price'])<span class="p">{{ $l['price'] }}</span>@endif</div>
@if($l['svg']){!! $l['svg'] !!}@endif<div class="c">{{ $l['code'] }}</div>@endif</div>@endforeach</div>
@endforeach
</body></html>
