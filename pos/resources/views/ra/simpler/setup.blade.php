@php
    $suUser = auth()->user(); $suSteps = \App\Services\RaFirstSetup::for($suUser) && !\App\Services\RaFirstSetup::skipped($suUser) ? \App\Services\RaFirstSetup::steps((int) $suUser->ra_shop_id) : [];
    $suDone = count(array_filter($suSteps, fn ($s) => $s['state'] === 'Complete')); $suNext = collect($suSteps)->first(fn ($s) => $s['state'] !== 'Complete');
@endphp
@if($suNext)
<style>
.su{margin-top:14px;padding:16px 18px}.su-top{display:flex;align-items:center;gap:10px 16px;flex-wrap:wrap}.su-top h2{margin:0;font-size:17px;flex:1 1 200px}.su-top h2 span{font-weight:600;color:#4f657b;font-size:14px;margin-left:6px}.su-top form{margin:0}
.su ol{list-style:none;margin:12px 0 0;padding:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.su li a{display:block;height:100%;padding:11px 13px;border:1px solid var(--stroke);border-radius:11px;color:#33475b}.su li a:hover{border-color:#1561ba}
.su li b{display:block;color:#122c49}.su li em{font-style:normal;font-weight:700;font-size:12.5px;color:#4f657b}.su .Complete em{color:#17683d}.su .Next a{border-color:#1561ba}.su .Next em{color:#125196}.su .Needs em{color:#96330d}.su li small{display:block;font-size:12.5px;color:#4f657b}
@media(max-width:900px){.su ol{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:610px){.su ol{display:none}}
</style>
<section class="card su" id="setup" tabindex="-1" aria-labelledby="su-h"><div class="su-top"><h2 id="su-h">Set up your shop <span>{{ $suDone }} of {{ count($suSteps) }} done</span></h2>
<a class="btn" href="{{ $suNext['url'] }}">Continue: {{ $suNext['name'] }}</a><form method="POST" action="{{ route('ra.first-setup') }}">@csrf<input type="hidden" name="skip" value="1"><button class="btn light">Skip for now</button></form></div>
<ol>@foreach($suSteps as $s)<li class="{{ strtok($s['state'], ' ') }}"><a href="{{ $s['url'] }}"><b>{{ $s['name'] }}</b><em>{{ $s['state'] }}</em><small>{{ $s['note'] }}</small></a></li>@endforeach</ol></section>
@endif
