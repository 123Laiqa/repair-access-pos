@extends('ra.layout')
@section('title', 'Website sections')
@section('topbar', 'Website sections')
@section('content')
<h1>Website sections</h1>
<p class="sub">Choose which sections your customer website shows. Hide the ones your shop does not run.
Your website must keep at least one section.</p>
@if(session('message'))<p class="notice">{{ session('message') }}</p>@endif
@if($errors->any())<p class="error">{{ $errors->first() }}</p>@endif
<div class="grid two">
@foreach($sections as $key => $section)
    <section class="card">
        <h2>{{ $section['name'] }}</h2>
        <p><strong>{{ $section['enabled'] ? 'Shown on your website' : 'Hidden' }}</strong></p>
        @unless($section['published'])
            <p class="sub">This section is saved now and appears on your website once trade parts are switched on for your shop.</p>
        @endunless
        <form method="POST" action="{{ route('ra.website.sections.update', $key) }}">
            @csrf
            <input type="hidden" name="enabled" value="{{ $section['enabled'] ? '0' : '1' }}">
            <button type="submit">{{ $section['enabled'] ? 'Hide '.$section['name'] : 'Show '.$section['name'] }}</button>
        </form>
    </section>
@endforeach
</div>
@endsection
