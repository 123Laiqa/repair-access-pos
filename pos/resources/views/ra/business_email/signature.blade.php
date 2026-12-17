@extends('ra.layout')
@section('title','Email signature')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Your signature</h1><p class="sub">Added to new emails and replies you write from {{ $mb->email }}. Only you use this signature.</p></div>
@if($boxes->count()>1)<form method="get"><label for="mb">Mailbox</label><select id="mb" name="mb" onchange="this.form.submit()">@foreach($boxes as $b)<option value="{{ $b->id }}" @selected($b->id===$mb->id)>{{ $b->email }}</option>@endforeach</select></form>@endif</div>
@include('ra.business_email._hub', ['hub' => 'signature'])
<form method="post" action="{{ route('ra.email.signature.save') }}" class="card">@csrf<input type="hidden" name="mailbox_id" value="{{ $mb->id }}">
<label for="body">Signature</label><textarea id="body" name="body" rows="6" maxlength="2000">{{ old('body', $body ?? $suggested) }}</textarea>
<span class="tiny">@if($body===null)Suggested from your name and your shop's public phone and email. @endif Leave it empty to stop adding a signature.</span>
<p class="actions" style="margin-top:16px"><button class="btn" type="submit">Save signature</button></p></form>
@endsection
