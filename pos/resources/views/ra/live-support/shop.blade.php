@extends('ra.layout')
@section('title', 'Live help')
@section('topbar', 'Live help')
@section('content')
@php($reasons = ['stopped_by_shop' => 'You stopped sharing', 'stopped_by_staff' => 'Support ended it', 'expired' => 'Time limit reached', 'left_pos' => 'You left the POS', 'code_unused' => 'Code not used in time', 'privacy_lock' => 'Privacy Lock', 'signed_out' => 'You signed out', 'restarted' => 'Replaced by a new share'])
<div class="pagehead"><div><div class="eyebrow">Help · Soft Access support</div><h1>Live help</h1>
<p class="sub">Let a Soft Access support person see the POS page you are on while you talk to them. They can only look; they cannot click, type or change anything.</p></div></div>

@if($session)
<div class="card ls-now">
    @if($session->status === 'waiting')
        <h2>Read this code to Soft Access support</h2>
        @if($code)
            <p class="ls-code" aria-label="Code {{ implode(' ', str_split($code)) }}">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</p>
        @else
            <p class="notice error">The code is only shown once, in the window where you started sharing. Stop and start again to get a new code.</p>
        @endif
        <p class="tiny">The code works once and must be used by {{ \Illuminate\Support\Carbon::parse($session->join_by, 'UTC')->setTimezone('Europe/London')->format('H:i') }} UK time. Only give it to Soft Access staff you are speaking to.</p>
    @else
        <h2><span class="pill warn">Sharing now</span> {{ $viewer ?? 'Soft Access support' }} can see your POS pages</h2>
        <p class="tiny">Sharing ends automatically at {{ \Illuminate\Support\Carbon::parse($session->expires_at, 'UTC')->setTimezone('Europe/London')->format('H:i') }} UK time.</p>
    @endif
    <ul class="ls-list">
        <li>Only POS pages are shared, never other tabs, apps or your desktop.</li>
        <li>Anything typed into a box shows as dots. Passwords, sign-in, security and payment pages are hidden.</li>
        <li>Nothing is recorded. The page copy passes through our server and is not kept.</li>
        <li>Sharing stops when you leave the POS, sign out, press Stop, or after {{ config('ra_live_support.session_minutes') }} minutes.</li>
    </ul>
    <form method="POST" action="{{ route('ra.live_support.stop', $session->id) }}">@csrf<button class="btn" type="submit">Stop sharing</button></form>
</div>
@else
<div class="card">
    <h2>Share your POS with support</h2>
    <ul class="ls-list">
        <li><b>POS only.</b> Support sees the POS page you are on, not other tabs, apps or your desktop.</li>
        <li><b>View only.</b> They cannot click, type or change anything.</li>
        <li><b>Private boxes stay private.</b> Anything typed into a box shows as dots. Passwords, sign-in, security and payment pages are hidden.</li>
        <li><b>Not recorded.</b> The page copy passes through our server and is not kept.</li>
        <li><b>You stay in control.</b> A banner shows while you share. Stop at any time; it also stops when you leave the POS, sign out or after {{ config('ra_live_support.session_minutes') }} minutes.</li>
    </ul>
    <form method="POST" action="{{ route('ra.live_support.start') }}" class="ls-start">@csrf
        <label class="ls-consent"><input type="checkbox" name="consent" value="1" required> I agree to let Soft Access support see my POS pages, view only, until I stop sharing.</label>
        <button class="btn" type="submit">Start sharing and get a code</button>
    </form>
    <p class="tiny">Voice calls and sharing your whole screen are not available yet.</p>
</div>
@endif

<div class="card"><h2>Your recent sessions</h2><div class="table-wrap"><table><thead><tr><th>Started</th><th>Support person</th><th>Status</th><th>Ended</th></tr></thead><tbody>
@forelse($history as $h)
<tr><td>{{ \Illuminate\Support\Carbon::parse($h->created_at, 'UTC')->setTimezone('Europe/London')->format('D d M H:i') }}</td>
<td>{{ $h->viewer ?? '—' }}</td>
<td>@if($h->status === 'ended'){{ $reasons[$h->end_reason] ?? 'Ended' }}@elseif($h->status === 'live')<span class="pill warn">Sharing now</span>@else<span class="pill">Waiting for code</span>@endif</td>
<td>{{ $h->ended_at ? \Illuminate\Support\Carbon::parse($h->ended_at, 'UTC')->setTimezone('Europe/London')->format('H:i') : '—' }}</td></tr>
@empty<tr><td colspan="4" class="empty">No live help sessions yet.</td></tr>@endforelse
</tbody></table></div></div>
<style>
.ls-code{font:700 40px/1.1 ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.08em;margin:6px 0 10px}
.ls-list{margin:8px 0 16px;padding-left:20px;line-height:1.6}
.ls-start{display:flex;flex-direction:column;align-items:flex-start;gap:12px}
.ls-consent{display:flex;gap:10px;align-items:flex-start;font-weight:500}
.ls-consent input{width:auto;margin-top:3px}
.ls-now{margin-bottom:18px}
</style>
@endsection
