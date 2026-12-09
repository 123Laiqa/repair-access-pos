@extends('ra.layout')
@section('title', 'Homepage text')
@section('topbar', 'Website settings')
@section('content')
<div class="pagehead"><div><h1>Homepage text</h1>
<p class="sub">Publishing updates your customer website. Clear a field to restore its default text.</p></div>
<a class="btn light" href="/">View website</a></div>
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
<form class="card" method="post" action="{{ route('ra.website.page-copy.update') }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="revision" value="{{ old('revision', $copy['revision']) }}">
    <div class="form-grid">
        <label for="brand-name">Shop display name
            <input id="brand-name" name="brand_name" maxlength="100" value="{{ old('brand_name', $copy['brand_name']) }}">
        </label>
        @error('brand_name')<p role="alert">{{ $message }}</p>@enderror
        <label for="home-headline">Homepage heading
            <input id="home-headline" name="headline" maxlength="140" value="{{ old('headline', $copy['headline']) }}">
        </label>
        @error('headline')<p role="alert">{{ $message }}</p>@enderror
        <label for="home-intro">Homepage introduction
            <textarea id="home-intro" name="intro" maxlength="600" rows="3">{{ old('intro', $copy['intro']) }}</textarea>
        </label>
        @error('intro')<p role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn primary">Publish homepage text</button>
    </div>
</form>
@include('ra.website.public-contact-fields')
@endsection
