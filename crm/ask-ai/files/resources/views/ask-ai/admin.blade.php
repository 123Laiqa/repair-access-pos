@extends('layout')
@section('title', 'Ask AI settings')
@section('content')
<h1>Ask AI settings</h1>
<p class="sub">{{ $on ? 'On for all office staff' : 'Off' }} · {{ $connected ? 'AI server connected' : 'AI server not connected' }}</p>
<form class="card" method="post" action="{{ route('admin.ask-ai.save') }}">@csrf
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="on" value="1" @checked($on)> Show Ask AI to office staff</label>
<label for="ai-notes" style="margin-top:14px">What the AI should know</label>
<textarea id="ai-notes" name="notes" rows="14" maxlength="8000" required style="width:100%;box-sizing:border-box">{{ old('notes', $notes) }}</textarea>
<p class="small muted">The AI reads this before every answer. Add your services, prices and tone of voice. Don't add passwords or customers' details.</p>
<label for="ai-key">Token fingerprint</label>
<input id="ai-key" name="fingerprint" maxlength="70" autocomplete="off" style="width:100%;box-sizing:border-box" placeholder="{{ $saved ? 'Saved. Paste a new one to replace it' : '64 letters and numbers' }}">
<p class="small muted">The AI server's setup prints this. Never paste the token itself.</p>
<button class="btn">Save</button>
</form>
@endsection
