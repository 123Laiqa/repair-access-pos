@extends('ra.layout')
@section('title', 'Screen help')
@section('topbar', 'Screen help')
@section('content')
@php($C = \Illuminate\Support\Carbon::class)
@php($H = \App\Services\Computers\ScreenHelp::class)
<div class="pagehead"><div><h1>Screen help</h1><p class="sub">A shop asks, you offer, and the owner or a manager presses Allow in their app. You can see, not control. Nothing is recorded.</p></div><div class="actions"><a class="btn light" href="{{ route('ra.admin.computers') }}">Shops' computers</a></div></div>
@unless($ready)<div class="notice error" role="alert">This server has no memory folder for the pictures, so screen help can't start.</div>@endunless
@unless($enforced)<div class="notice error" role="status">Two-step sign-in is switched off for staff on this server. Screen help still asks for it.</div>@endunless
<div class="card"><h2>Open requests</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Till</th><th>Ticket</th><th>Asked by</th><th>State</th><th></th></tr></thead><tbody>
@forelse($open as $h)<tr><td>{{ $h->shop }}<div class="table-sub">{{ $h->branch }}</div></td><td>{{ $h->till }}</td><td>@if($h->ra_support_ticket_id)<a href="{{ route('ra.support.show', $h->ra_support_ticket_id) }}">{{ $h->ra_support_ticket_id }}: {{ $h->ticket }}</a>@else None @endif</td>
<td>{{ $h->asker }}<div class="table-sub">{{ $h->via === 'eva' ? 'through Eva, ' : '' }}{{ $C::parse($h->created_at)->tz('Europe/London')->format('H:i') }}</div></td>
<td>{{ ['asked' => 'Waiting for somebody', 'offered' => $h->viewer.' offered, waiting for Allow', 'live' => $h->viewer.' is helping'][$h->status] }}</td>
<td>@if($h->status === 'asked')<form method="post" action="{{ route('ra.admin.computer_help.offer', $h->uid) }}">@csrf<button class="btn small" @disabled(!$ready)>Offer to help</button></form>@elseif((int) $h->viewer_id === (int) auth()->id())<div class="actions">@if($mine($h->uid))<a class="btn small" href="{{ route('ra.admin.computer_help.show', $h->uid) }}">Open</a>@endif<form method="post" action="{{ route('ra.admin.computer_help.end', $h->uid) }}">@csrf<button class="btn small danger">End session</button></form></div>@endif</td></tr>
@empty<tr><td colspan="6" class="empty">Nobody is asking for help.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Past sessions</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Till</th><th>Helped by</th><th>Allowed by</th><th>Started</th><th>How it ended</th></tr></thead><tbody>
@forelse($past as $h)<tr><td>{{ $h->shop }}</td><td>{{ $h->till }}</td><td>{{ $h->viewer ?: 'Nobody' }}</td><td>{{ $h->allower ?: 'Not allowed' }}</td><td>{{ $h->started_at ? $C::parse($h->started_at)->tz('Europe/London')->format('j M H:i') : 'Did not start' }}</td><td>{{ $H::WHY[$h->end_why] ?? 'Ended' }}<div class="table-sub">{{ $C::parse($h->ended_at)->tz('Europe/London')->format('j M H:i') }}</div></td></tr>
@empty<tr><td colspan="6" class="empty">None yet.</td></tr>@endforelse</tbody></table></div></div>
<script>setTimeout(()=>{if(!document.activeElement||document.activeElement===document.body)location.reload()},10000)</script>
@endsection
