@extends('ra.layout')
@section('title','WhatsApp')
@section('topbar','WhatsApp')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Messages</div><h1>WhatsApp</h1>
<p class="sub">Customers' WhatsApp replies arrive here. Repair updates go out from your own number once it is connected.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
@if($usage)
  @if($usage['paused'])<div class="alert error" id="wa-paused">This month's WhatsApp limit is reached ({{ $usage['used'] }} of {{ $usage['cap'] }}). WhatsApp messages are paused until next month. The owner can raise the limit in Repair Access services.</div>
  @elseif($usage['warn'])<div class="alert" id="wa-warn">You have used {{ $usage['percent'] }}% of this month's WhatsApp limit ({{ $usage['used'] }} of {{ $usage['cap'] }}).</div>@endif
@endif

<div class="card"><h2>Your WhatsApp number</h2>
@if($number)
  <p><span class="badge ok">Connected</span> {{ $number->display_phone ?? 'Your number' }}</p>
  @if($isOwner)<form method="POST" action="{{ route('ra.whatsapp.disconnect') }}" onsubmit="return confirm('Disconnect your WhatsApp number?')">@csrf<button class="btn light">Disconnect</button></form>@endif
@elseif(!$isOwner)
  <p class="muted">The shop owner can connect the shop's WhatsApp number here.</p>
@elseif(!$signup)
  <p class="muted">Connecting your own number opens soon. Repair Access is finishing its set-up with Meta.</p>
@else
  <p>Connect your shop's WhatsApp Business number. A Meta window opens where you choose or create your business account and number. Messages are counted against your monthly WhatsApp limit.</p>
  <button class="btn" type="button" id="wa-connect">Connect WhatsApp</button>
  <form method="POST" action="{{ route('ra.whatsapp.connect') }}" id="wa-connect-form" hidden>@csrf
    <input type="hidden" name="code"><input type="hidden" name="waba_id"><input type="hidden" name="phone_number_id"></form>
  <script>
  (function () {
    var cfg = @json($signup), ids = {};
    window.addEventListener('message', function (e) {
      if (e.origin !== 'https://www.facebook.com' && e.origin !== 'https://web.facebook.com') return;
      try { var d = JSON.parse(e.data); if (d.type === 'WA_EMBEDDED_SIGNUP' && d.data) ids = d.data; } catch (x) {}
    });
    window.fbAsyncInit = function () { FB.init({ appId: cfg.app_id, autoLogAppEvents: true, xfbml: false, version: cfg.graph_version }); };
    var s = document.createElement('script'); s.async = true; s.crossOrigin = 'anonymous'; s.src = 'https://connect.facebook.net/en_GB/sdk.js'; document.head.appendChild(s);
    document.getElementById('wa-connect').addEventListener('click', function () {
      FB.login(function (res) {
        if (!res.authResponse || !res.authResponse.code) return;
        var f = document.getElementById('wa-connect-form');
        f.code.value = res.authResponse.code; f.waba_id.value = ids.waba_id || ''; f.phone_number_id.value = ids.phone_number_id || '';
        f.submit();
      }, { config_id: cfg.config_id, response_type: 'code', override_default_response_type: true, extras: Object.assign({ setup: {}, sessionInfoVersion: '3' }, cfg.feature_type ? { featureType: cfg.feature_type } : {}) });
    });
  })();
  </script>
@endif
</div>

<div class="card"><h2>Conversations</h2>
@if($threads->isEmpty())<p class="muted">No WhatsApp messages yet.</p>@else
<table class="table"><thead><tr><th>Customer</th><th>Last message</th><th>When</th><th></th></tr></thead><tbody>
@foreach($threads as $t)<tr><td>{{ $t->name ?? $t->phone }}@if($t->unread) <span class="badge">{{ $t->unread }} new</span>@endif</td>
<td>{{ \Illuminate\Support\Str::limit($t->last->body, 80) }}</td><td>{{ \Carbon\Carbon::parse($t->last->created_at)->format('j M H:i') }}</td>
<td><a class="btn soft" href="{{ route('ra.whatsapp.thread', $t->phone) }}">Open</a></td></tr>@endforeach
</tbody></table>@endif
</div>
@endsection
