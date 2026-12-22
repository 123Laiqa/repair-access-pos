@extends('ra.layout')
@section('title','WhatsApp')
@section('topbar','WhatsApp')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Messages</div><h1>WhatsApp</h1>
<p class="sub">Customers' WhatsApp replies arrive here. Repair updates go out from your own number once it is connected.</p></div></div>
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
@if($usage && !isset($usage['free']))
  @if($usage['paused'])<div class="notice error" id="wa-paused">This month's WhatsApp limit is reached ({{ $usage['used'] }} of {{ $usage['cap'] }}). WhatsApp messages are paused until next month. The owner can raise the limit in Repair Access services.</div>
  @elseif($usage['warn'])<div class="notice" id="wa-warn">You have used {{ $usage['percent'] }}% of this month's WhatsApp limit ({{ $usage['used'] }} of {{ $usage['cap'] }}).</div>@endif
@endif

<div class="card"><h2>Your WhatsApp number</h2>
@if($number)
  <p><span class="badge ok">Connected</span> {{ $number->display_phone ?? 'Your number' }}</p>
  @if($t = json_decode((string) $number->templates, true))<p>Messages Meta must approve: @foreach($t as $name => $st){{ $name === config('ra_whatsapp.promo_template') ? 'offers' : 'repair updates' }} <strong>{{ ['APPROVED' => 'approved', 'REJECTED' => 'refused', 'NOT_CREATED' => 'not set up'][$st] ?? 'being checked' }}</strong>@if(!$loop->last), @endif @endforeach</p>@endif
  @if($isOwner)<form method="POST" action="{{ route('ra.whatsapp.disconnect') }}" onsubmit="return confirm('Disconnect your WhatsApp number?')">@csrf<button class="btn light">Disconnect</button></form>@endif
@elseif(!$isOwner)
  <p class="muted">The shop owner can connect the shop's WhatsApp number here.</p>
@elseif(!$signup)
  <p class="muted">Connecting your own number opens soon. Repair Access is finishing its set-up with Meta.</p>
@else
  <p>A Meta window opens. Sign in with your own Facebook, then choose or create your business and number. You don't need a developer account.@if(!$paidByShop) Messages are counted against your monthly WhatsApp limit.@endif</p>
  <div class="actions">
  @if($signup['feature_type'])<button class="btn" type="button" data-wa-connect="app">Use my WhatsApp Business app number</button><button class="btn light" type="button" data-wa-connect="new">Use a different number</button>
  @else<button class="btn" type="button" data-wa-connect="new">Connect WhatsApp</button>@endif
  </div>
  <p class="muted">{{ $signup['feature_type'] ? 'With the first choice you keep using the WhatsApp Business app on your phone as well. If you use ordinary WhatsApp, move that number to the free WhatsApp Business app first.' : 'Use a number that is not already on WhatsApp on a phone.' }}</p>
  <p class="notice error" id="wa-error" role="alert" hidden></p>
  <form method="POST" action="{{ route('ra.whatsapp.connect') }}" id="wa-connect-form" hidden>@csrf
    <input type="hidden" name="code"><input type="hidden" name="waba_id"><input type="hidden" name="phone_number_id"><input type="hidden" name="phone_app" value="0"></form>
  <script>
  (function () {
    var cfg = @json($signup), ids = null, code = null, sent = false, f = document.getElementById('wa-connect-form'), err = document.getElementById('wa-error');
    function problem(t) { err.textContent = t; err.hidden = false; }
    // Meta sends the account details and the one-time code separately, in either order. The code only lasts about 30 seconds.
    function finish() {
      if (sent || !code || !ids) return;
      sent = true; f.code.value = code; f.waba_id.value = ids.waba_id || ''; f.phone_number_id.value = ids.phone_number_id || ''; f.submit();
    }
    window.addEventListener('message', function (e) {
      if (e.origin !== 'https://www.facebook.com' && e.origin !== 'https://web.facebook.com') return;
      try { var d = JSON.parse(e.data); } catch (x) { return; }
      if (d.type !== 'WA_EMBEDDED_SIGNUP') return;
      if (String(d.event).indexOf('FINISH') === 0 && d.data) { ids = d.data; f.phone_app.value = d.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING' ? 1 : 0; finish(); }
      else if (d.event === 'ERROR' || (d.data && d.data.error_message)) problem('Meta said: ' + ((d.data && d.data.error_message) || 'something went wrong') + '. Please try again.');
    });
    window.fbAsyncInit = function () { FB.init({ appId: cfg.app_id, autoLogAppEvents: true, xfbml: false, version: cfg.graph_version }); };
    var s = document.createElement('script'); s.async = true; s.crossOrigin = 'anonymous'; s.src = 'https://connect.facebook.net/en_GB/sdk.js'; document.head.appendChild(s);
    document.querySelectorAll('[data-wa-connect]').forEach(function (b) { b.addEventListener('click', function () {
      err.hidden = true; ids = null; code = null;
      if (!window.FB) { problem('Meta\'s window could not load. Turn off any ad blocker for this page and try again.'); return; }
      FB.login(function (res) {
        if (!res.authResponse || !res.authResponse.code) { problem('WhatsApp was not connected. You can try again when you are ready.'); return; }
        code = res.authResponse.code; finish();
        setTimeout(function () { if (!sent) problem('Meta did not tell us which number you chose. Please try again.'); }, 8000);
      }, { config_id: cfg.config_id, response_type: 'code', override_default_response_type: true, extras: Object.assign({ setup: {}, sessionInfoVersion: '3' }, b.dataset.waConnect === 'app' ? { featureType: cfg.feature_type } : {}) });
    }); });
  })();
  </script>
@endif
</div>

@if($paidByShop)
<div class="card" id="wa-costs"><h2>What it costs</h2>
<p>Meta charges your shop directly, on the card you add in your Meta account.</p>
<div><table class="table" style="min-width:0"><thead><tr><th>Message</th><th>Meta's charge</th></tr></thead><tbody>
<tr><td>Customers messaging you</td><td>Free</td></tr>
<tr><td>Your replies within 24 hours</td><td>First {{ number_format(config('ra_whatsapp.free_replies')) }} a month free, then charged for each one</td></tr>
<tr><td>Automatic repair updates</td><td>Charged for each one</td></tr>
<tr><td>Offers</td><td>Charged for each one, at a higher price</td></tr></tbody></table></div>
@if($number && $usage)<p>Replies sent from the POS this month: <strong>{{ $usage['replies'] }}</strong> of about {{ number_format($usage['free']) }} free.</p>@endif
<p>Without a card, Meta stops your replies once the free ones are used, and may not send repair updates or offers.</p>
<div class="actions">@if($isOwner)<a class="btn {{ $number ? 'primary' : 'light' }}" href="https://business.facebook.com/wa/manage/home/" target="_blank" rel="noopener">Add your card in WhatsApp Manager</a>@endif
<a class="btn light" href="https://whatsappbusiness.com/products/platform-pricing/" target="_blank" rel="noopener">See Meta's prices</a></div></div>
@endif

<div class="card"><h2>Conversations</h2>
@if($threads->isEmpty())<p class="muted">No WhatsApp messages yet.</p>@else
<div style="overflow-x:auto"><table class="table"><thead><tr><th>Customer</th><th>Last message</th><th>When</th><th></th></tr></thead><tbody>
@foreach($threads as $t)<tr><td><a href="{{ route('ra.whatsapp.thread', $t->phone) }}">{{ $t->name ?? $t->phone }}</a>@if($t->unread) <span class="badge">{{ $t->unread }} new</span>@endif</td>
<td>{{ \Illuminate\Support\Str::limit($t->last->body, 80) }}</td><td>{{ \Carbon\Carbon::parse($t->last->created_at)->format('j M H:i') }}</td>
<td><a class="btn soft" href="{{ route('ra.whatsapp.thread', $t->phone) }}">Open</a></td></tr>@endforeach
</tbody></table></div>@endif
</div>
@endsection
