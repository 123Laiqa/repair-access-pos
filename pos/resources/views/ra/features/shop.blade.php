@extends('ra.layout')
@section('title', 'Manage Features')
@section('topbar', 'Manage Features')
@section('content')
<h1>Manage Features</h1>
<p class="sub">Turn shop modules and their navigation on or off. Disabled pages also reject direct access. Records remain saved. Some essential setup screens stay available.</p>
<div class="grid two">
@foreach($features as $key => $feature)
    <section class="card">
        <h2>{{ $feature['name'] }}</h2>
        <p>{{ $feature['description'] }}</p>
        @if($feature['entitled'])
            <p><strong>{{ $feature['enabled'] ? 'On' : 'Off' }}</strong></p>
            <form method="POST" action="{{ route('ra.features.preference', $key) }}">@csrf
                <input type="hidden" name="enabled" value="{{ $feature['enabled'] ? '0' : '1' }}">
                <button class="btn {{ $feature['enabled'] ? 'light' : '' }}" aria-label="Turn {{ $feature['enabled'] ? 'off' : 'on' }} {{ $feature['name'] }}">Turn {{ $feature['enabled'] ? 'off' : 'on' }}</button>
            </form>
            @if($key === 'royal-mail' && $feature['enabled'])
                <p><a href="{{ route('ra.royal-mail.settings') }}">Manage Royal Mail connection</a></p>
            @endif
            @if($key === 'website-customer-receipts' && $feature['enabled'])
                <p><a href="{{ route('ra.website.customer-emails') }}">Manage customer emails</a></p>
            @endif
            @if($key === 'website-merchandising' && $feature['enabled'])
                <p><a href="{{ route('ra.website.home-sections') }}">Manage Buy homepage</a></p>
            @endif
        @else
            <p><strong>Outside your plan</strong></p>
            <p>Contact your platform administrator for access. Your saved preference is {{ $feature['preferred'] ? 'on' : 'off' }}.</p>
        @endif
    </section>
@endforeach
</div>
@endsection
