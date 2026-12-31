@extends('ra.mfa._shell')
@section('title', 'Save your recovery codes')
@section('body')
<h1>Save your recovery codes</h1>
<p class="sub">If you lose your phone, each of these codes lets you sign in once. Store them somewhere safe (not on the same phone). They will not be shown again.</p>
<div class="codes">@foreach($codes as $c)<span>{{ $c }}</span>@endforeach</div>
<a class="btn" href="{{ $next ?? route('ra.home') }}" style="text-align:center;line-height:44px;text-decoration:none">I’ve saved them — continue</a>
@endsection
