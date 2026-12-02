@extends('ra.layout')
@section('title', 'One-time Website API Keys')
@section('topbar', 'Website API Management')
@section('content')
<style>.w128-secret{display:block;overflow-wrap:anywhere;white-space:pre-wrap;padding:14px;background:#eef3f8;border-radius:9px;font-family:monospace}.w128-secret-warning{color:#a53333}</style>
<h1>Save these keys now</h1><p><strong>Shown only once.</strong> Copy each token into secure server-side configuration. Do not send tokens through chat or screenshots. Reloading this page will not recover them.</p>
@foreach($issued as $item)<section class="card"><strong>Client #{{ $item['id'] }} — {{ $item['scope'] }}</strong><code class="w128-secret">{{ $item['token'] }}</code></section>@endforeach
<p><a href="{{ route('ra.w128.apis.index') }}">Return to Website API Management</a></p>
@endsection
