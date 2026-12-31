@extends('ra.layout')
@section('title', "Shops' computers")
@section('topbar', "Shops' computers")
@section('content')
@php($R = config('ra_computer.ready'))
<div class="pagehead"><div><h1>Shops' computers</h1><p class="sub">Eva and screen help in the desktop app. {{ in_array(true, $R, true) ? '' : 'Neither part is ready yet, so nothing can run.' }}</p></div>@if(\App\Services\Computers\ScreenHelp::anywhere() && \App\Services\Computers\ScreenHelp::helper(auth()->user()))<div class="actions"><a class="btn" href="{{ route('ra.admin.computer_help') }}">Screen help requests</a></div>@endif</div>
<div class="card"><h2>{{ $master->stopped ? 'Stopped for every shop' : 'One stop for every shop' }}</h2>
<p>{{ $master->stopped ? 'Neither part can start anywhere until you allow it again.' : 'Ends any job or screen help on every shop\'s computer, and keeps both from starting again.' }}</p>
<form method="post" action="{{ route('ra.admin.computers.set') }}">@csrf @if($master->stopped)<button class="btn" name="do" value="allow">Allow again</button>@else<button class="btn danger" name="do" value="stop">Stop on every computer</button>@endif</form></div>
<div class="card"><h2>Computers with the app</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Computer</th><th>App version</th><th>Last connected</th><th>Eva</th><th>Screen help</th></tr></thead><tbody>
@forelse($computers as $c)<tr><td>{{ $c->shop }}</td><td>{{ $c->name }}<div class="table-sub">{{ $c->platform ?: 'Desktop' }}</div></td><td>{{ $c->app_version ?: 'Not known' }}</td><td>{{ $c->last_seen_at ? \Illuminate\Support\Carbon::parse($c->last_seen_at)->tz('Europe/London')->format('j M H:i') : 'Not yet' }}</td><td>{{ $c->eva_on && $R['eva'] ? 'On' : 'Off' }}</td><td>{{ $c->help_on && $R['help'] ? 'On' : 'Off' }}</td></tr>
@empty<tr><td colspan="6">No shop uses the app yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
