@extends('ra.layout')
@section('title', count($apps) === 1 ? 'Connect '.$apps[0]['name'] : 'Connected apps')
@section('topbar', 'Plugins')
@section('content')
@include('ra.connector._style')
<div class="ca">
<h1>{{ count($apps) === 1 ? 'Connect '.$apps[0]['name'] : 'Connected apps' }}</h1>
<p class="sub">Run your POS by typing or talking. Each person signs in with their own POS login and can only do what that login can do.</p>
@if($cards->isNotEmpty())
<div class="card"><h2>Waiting for your yes</h2>
@foreach($cards as $c)<div class="row"><span><b>{{ $c['title'] }}</b>{{ $c['near'] }}</span><a class="btn small" href="{{ route('ra.connector.card', $c['ref']) }}">Look<span class="sr-only"> at {{ $c['title'] }}</span></a></div>@endforeach
</div>
@endif
@foreach($apps as $a)
@php($pilot = \App\Services\Connector\PilotConnector::supports($a['key']))
<div class="card" id="app-{{ $a['key'] }}">
<h2>{{ $a['name'] }} for your shop</h2>
@if($owner)
<div class="row"><span><b>{{ $a['name'] }} is {{ $a['enabled'] ? 'on' : 'off' }}</b>{{ $a['enabled'] ? 'Turning it off disconnects everyone at once.' : 'Turn it on, then each person connects with their own login.' }}
@if($pilot)<br>Shop, branch and role only. Owners and managers can preview anonymous repairs.
@elseif(!$a['enabled'] && $a['key']==='chatgpt')<br><strong>{{ $a['see_data'] ? 'When enabled, ChatGPT may receive exact match status, permitted stock counts and repair status. No financial reports or raw customer contact records.' : 'When you turn it on, ChatGPT will not see customer matches, repair status or stock counts. You may enable limited access below.' }}</strong>
@elseif(!$a['enabled'])<br><strong>{{ $a['see_data'] ? 'When you turn it on, '.$a['name'].' will see customers, stock, costs and sales. Each person\'s '.$a['name'].' sees only what their own POS login can see. These details are sent to '.$a['name'].' to answer. You can stop this below, now or later.' : 'When you turn it on, '.$a['name'].' will not see customer names, stock counts, costs or totals. You can allow it below.' }}</strong>@endif</span>
<form method="POST" action="{{ route('ra.connector.switch') }}">@csrf<input type="hidden" name="assistant" value="{{ $a['key'] }}"><input type="hidden" name="what" value="enabled"><input type="hidden" name="to" value="{{ $a['enabled'] ? 0 : 1 }}"><button class="btn {{ $a['enabled'] ? 'light' : '' }}">{{ $a['enabled'] ? 'Turn off' : 'Turn on' }}</button></form></div>
@unless($pilot)
<div class="row"><span>@if($a['key']==='chatgpt')<b>Allow limited customer matches, repair status and stock: {{ $a['see_data'] ? 'yes' : 'no' }}</b>{{ $a['see_data'] ? 'Requested matches, permitted counts and repair status may be sent to ChatGPT. A person must approve full customer changes in the POS. No financial reports.' : 'Only selling prices and anonymous repair booking are available; customer, repair-status and stock access stays off.' }}
@else<b>Let {{ $a['name'] }} see customer details and sales: {{ $a['see_data'] ? 'yes' : 'no' }}</b>{{ $a['see_data'] ? ($a['enabled'] ? 'It sees' : 'Once on, it sees').' what each person can see: customers, stock, costs and sales. They are sent to '.$a['name'].' to answer.' : 'It sees your selling prices and page names, but no customer names, stock counts, costs or totals.' }}@endif</span>
<form method="POST" action="{{ route('ra.connector.switch') }}">@csrf<input type="hidden" name="assistant" value="{{ $a['key'] }}"><input type="hidden" name="what" value="see_data"><input type="hidden" name="to" value="{{ $a['see_data'] ? 0 : 1 }}"><button class="btn light">{{ $a['see_data'] ? 'Stop this' : 'Allow' }}<span class="sr-only"> {{ $a['key']==='chatgpt' ? 'limited customer matches, repair status and stock' : 'customer details and sales' }}</span></button></form></div>
@endunless
@elseif(!$a['enabled'])
<p>The shop owner has not turned {{ $a['name'] }} on yet.</p>
@endif
@if($a['enabled'] && $may)
<h2 style="margin-top:14px">How to connect</h2>
<ol>
@if($pilot)
<li>{{ \App\Services\Connector\Connector::assistants()[$a['key']]['setup'] }}. Use your own approved OAuth connection to {{ $url }}.</li>
@elseif($a['key'] === 'claude')
<li>Open Claude and go to Settings, then Connectors. On a work account, the account's owner adds it first.</li>
<li>Press Add custom connector. Call it Repair Access and paste this address:
<div class="copy"><label class="sr-only" for="ca-url-{{ $a['key'] }}">Connector address</label><input id="ca-url-{{ $a['key'] }}" readonly value="{{ $url }}"><button type="button" class="btn light" data-ca-copy>Copy</button></div></li>
<li>Press Connect, sign in with your POS login and press Yes, connect.</li>
<li>In a new chat, ask: “What can you do in my POS?”</li>
@else
<li>In ChatGPT, use the Repair Access plugin when published, or the approved custom MCP connection if your account supports it. For that testing connection, use this address:
<div class="copy"><label class="sr-only" for="ca-url-{{ $a['key'] }}">Connector address</label><input id="ca-url-{{ $a['key'] }}" readonly value="{{ $url }}"><button type="button" class="btn light" data-ca-copy>Copy</button></div></li>
<li>Sign in with your POS login and press Yes, connect.</li>
@endif
</ol>
@if($pilot)
<p>Preview only. Review and enter bookings yourself in the POS.</p>
@elseif($a['key'] === 'chatgpt')
<p class="tiny">This first connector supports prices and repair booking. Optional bounded customer matches, repair status, stock and draft estimates need owner consent; contact changes need the person's own POS tap. Financial reports, payments, refunds, deletes and outgoing customer messages stay in the POS. Availability depends on the ChatGPT account and publication status.</p>
@else
<p class="tiny">Prices and everyday records are saved after you say yes in the chat. Payments, refunds, deletes and messages to customers wait here for your tap. Passwords, payment keys and your plan are never changed from a chat.</p>
@endif
@endif
</div>
@endforeach
<div class="card"><h2>{{ $owner ? 'Who is connected' : 'Your connections' }}</h2>
@forelse($links as $l)
<div class="row"><span><b>{{ $l->name }}</b>{{ \App\Services\Connector\Connector::name($l->assistant) }}. Last used {{ $l->last_used_at ? \Illuminate\Support\Carbon::parse($l->last_used_at)->diffForHumans() : 'never' }}</span>
<form method="POST" action="{{ route('ra.connector.disconnect', $l->id) }}">@csrf<button class="btn light">Disconnect<span class="sr-only"> {{ $l->name }}</span></button></form></div>
@empty
<p class="muted">Nobody is connected.</p>
@endforelse
</div>
<div class="card"><h2>What was done</h2>
@if($log->isEmpty())<p class="muted">Nothing yet.</p>@else
@php($say = ['ok' => 'Looked', 'refused' => 'Not allowed', 'waits_yes' => 'Asked in the chat', 'waits_tap' => 'Waited for a tap', 'done' => 'Saved', 'not_saved' => 'Not saved', 'declined' => 'You said no'])
<div class="table-wrap"><table><thead><tr><th>When</th><th>Who</th><th>What</th><th>How it went</th></tr></thead><tbody>
@foreach($log as $l)<tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->timezone('Europe/London')->format('j M, H:i') }}</td><td>{{ $l->name ?? 'Someone who left' }}</td><td>{{ $titles[$l->did] ?? $l->did }}@if($l->where_to), {{ str_replace(['ra.', '.', '_', '-'], ['', ' ', ' ', ' '], $l->where_to) }}@endif</td><td>{{ $say[$l->outcome] ?? $l->outcome }}</td></tr>@endforeach
</tbody></table></div>
<p class="tiny">This list never shows customer details.</p>
@endif
</div>
</div>
<script>
document.querySelectorAll('[data-ca-copy]').forEach(b=>b.addEventListener('click',async()=>{const i=b.previousElementSibling;i.select();try{await navigator.clipboard.writeText(i.value);}catch(e){document.execCommand('copy');}b.textContent='Copied';setTimeout(()=>b.textContent='Copy',2000);}));
</script>
@endsection
