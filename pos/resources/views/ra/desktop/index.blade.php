@extends('ra.layout')
@section('title','Desktop app')
@section('topbar','Desktop app')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Repair Access POS</div><h1>Desktop app</h1><p class="sub">Install the POS on a shop computer. It uses the same sign-in, roles and branches as the web POS.</p></div></div>
<div class="grid two" data-ra-desktop-page>
@foreach($builds as $b)
<section class="card" data-os="{{ $b['os'] }}">
<h2>{{ $b['label'] }} <span class="pill" data-ra-desktop-recommended hidden>This computer</span></h2>
@if($b['available'])
<p>Version {{ $b['version'] }}@if($b['released_at']) · released {{ $b['released_at'] }}@endif</p>
<p><a class="btn" href="{{ route('ra.desktop.download', $b['os']) }}">Download for {{ $b['label'] }}</a></p>
<p class="tiny">Signed installer. SHA-256 checksum: <code style="overflow-wrap:anywhere">{{ $b['sha256'] }}</code></p>
@elseif($b['os'] === 'windows' && in_array(auth()->user()->ra_role, ['owner','manager'], true) && auth()->user()->ra_shop_id && \App\Support\RaWindowsTill::build())
<p><b>Early version</b></p>
<p class="tiny">It has no certificate yet, so Windows shows a warning. The page explains what to do.</p>
<p><a class="btn" href="{{ route('ra.devices.index') }}#windows-app">Get the Windows app</a></p>
@else
<p><b>Coming soon</b></p>
<p class="tiny">The {{ $b['label'] }} installer isn't available yet. Keep using the POS in your browser; nothing changes for your shop.</p>
@endif
</section>
@endforeach
</div>
@endsection
