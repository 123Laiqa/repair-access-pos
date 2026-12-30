@php $raSign = \App\Services\Phones\PhoneSigns::for(auth()->user(), request()->route()?->getName()); @endphp
@if($raSign)
<style>.ra-place{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;background:#eaf4ff;border-radius:14px;padding:12px 18px;margin:0 0 16px;color:#122c49;font-size:15px}.ra-place b{font-size:16px}.ra-place span{flex:1 1 320px}.ra-place a{font-weight:700;color:#1162c0;min-height:44px;display:inline-flex;align-items:center}@media print{.ra-place{display:none}}</style>
<div class="ra-place" role="note"><b>{{ $raSign[0] }}</b><span>{{ $raSign[1] }}</span>@if($raSign[3])<a href="{{ $raSign[3] }}">{{ $raSign[2] }}</a>@endif</div>
@endif
