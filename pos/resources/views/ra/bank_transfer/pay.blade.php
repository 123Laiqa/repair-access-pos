@extends('ra.layout')
@section('title','Pay by bank transfer')
@section('topbar','Billing')
@section('content')
@php $B = \App\Services\RaBankTransfer::class; $day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y'); @endphp
<style>.bt{max-width:620px}.bt dl{margin:14px 0 0}.bt dl>div{display:flex;align-items:center;gap:12px;border-top:1px solid var(--stroke);padding:11px 0}.bt dt{width:130px;color:var(--muted);font-size:13px}.bt dd{margin:0;flex:1;font-size:18px;font-weight:750;color:var(--dark);overflow-wrap:anywhere}
.bt .ref{background:var(--sky);border-radius:10px;padding-left:12px;padding-right:12px}@media(max-width:610px){.bt dl>div{flex-wrap:wrap;gap:4px 12px}.bt dt{width:100%}}</style>
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.billing.bank') }}">Your bank transfer payments</a></div><h1>{{ $p->name }}</h1></div></div>
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card bt"><p style="margin:0" role="status">@include('ra.bank_transfer._status', ['status' => $p->status, 'words' => $B::SHOP_SAYS])</p>
@if($p->status === 'received')
<p>Thank you. We received {{ $B::money((int) $p->amount_pence) }} with reference <strong>{{ $p->reference }}</strong>.@if($p->minutes) {{ number_format($p->minutes) }} minutes with Eva were added.@endif @if($p->covers_from) This pays for {{ $day($p->covers_from) }} to {{ $day(\Carbon\Carbon::parse($p->covers_to)->subDay()) }}.@endif</p>
@elseif($p->status === 'cancelled')
<p>This payment was cancelled. Please don’t send money for it. If you already did, tell us the reference <strong>{{ $p->reference }}</strong>.</p>
@elseif(!$bank)
<p>Our bank details are being changed. Please don’t send this payment yet, and look here again later.</p>
@else
<p>@if($p->status === 'not_received')We have not found this payment in our bank yet. If you sent it, please contact us. If not, you can still send it with the details below.@else Send this amount from your bank, with this reference. {{ $p->kind === 'topup' ? 'Your minutes are added' : ($p->period_no > 1 ? 'We mark it paid' : 'Your plan starts') }} once we see the money.@endif</p>
<dl>
@foreach(array_filter([['Amount', $B::money((int) $p->amount_pence), number_format($p->amount_pence / 100, 2, '.', '')], ['Reference', $p->reference, $p->reference], ['Account name', $bank['name'], $bank['name']], ['Sort code', $bank['sort'], $bank['sort']], ['Account number', $bank['account'], $bank['account']], $bank['bank'] !== '' ? ['Bank', $bank['bank'], null] : null]) as [$n, $v, $copy])
<div @class(['ref' => $n === 'Reference'])><dt>{{ $n }}</dt><dd>{{ $v }}</dd>@if($copy !== null)<button type="button" class="btn light small" data-copy="{{ $copy }}" aria-label="Copy {{ strtolower($n) }}">Copy</button>@endif</div>
@endforeach
</dl>
@if($p->vat_pence)<p class="muted">{{ $B::money((int) $p->net_pence) }} plus {{ $B::money((int) $p->vat_pence) }} VAT.</p>@endif
@if($p->covers_from)<p class="muted">Pays for {{ $day($p->covers_from) }} to {{ $day(\Carbon\Carbon::parse($p->covers_to)->subDay()) }}.</p>@endif
<p class="muted">Use this reference for this payment only. Your next payment gets a new one.</p>
@if(\App\Services\AgentChat\RaAgentChat::for(auth()->user()) && in_array($p->id, array_column($B::provable(auth()->user()), 'id')))<p>@if($proof)You sent a screenshot on {{ \Carbon\Carbon::parse($proof)->timezone('Europe/London')->format('j M Y H:i') }}. @else Paid it? Send Eva a screenshot so we can find it faster. In the chat, press Add file and pick the picture. @endif <a href="{{ route('ra.agent') }}">Open the chat</a></p>@endif
@if($p->status === 'waiting' && $p->period_no < 2)<form method="POST" action="{{ route('ra.billing.bank.cancel', $p->id) }}" onsubmit="return confirm('Cancel this payment? Only do this if you have not sent the money.')">@csrf<button class="btn light small">Cancel this payment</button></form>@endif
<script>
document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
  let ok = true;
  try { await navigator.clipboard.writeText(b.dataset.copy); }
  catch (e) { const t = document.createElement('textarea'); t.value = b.dataset.copy; document.body.append(t); t.select(); ok = document.execCommand('copy'); t.remove(); b.focus(); }
  b.textContent = ok ? 'Copied' : 'Not copied'; setTimeout(() => { b.textContent = 'Copy'; }, 2000);
}));
</script>
@endif
</div>
@endsection
