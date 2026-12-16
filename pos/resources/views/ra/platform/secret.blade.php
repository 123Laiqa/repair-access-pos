@extends('ra.layout')
@section('title', $title)
@section('topbar','Integrations')
@section('content')
<style>.ra-secret{display:block;overflow-wrap:anywhere;white-space:pre-wrap;padding:14px;background:#eef3f8;border-radius:9px;font-family:monospace}</style>
<h1>Save this now</h1><p><strong>It is shown only once.</strong> Put it in your other system's secure settings. Don't send it by chat, email or screenshot. Reloading this page won't show it again.</p>
@foreach($items as $item)<section class="card"><strong>{{ $item['label'] }}</strong><code class="ra-secret">{{ $item['secret'] }}</code></section>@endforeach
<p><a href="{{ route('ra.integrations') }}">Back to Integrations</a></p>
@endsection
