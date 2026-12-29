@extends('ra.layout')
@section('title', 'Trade website')
@section('topbar', 'Trade website')
@php
$m = fn ($p) => '£'.number_format($p / 100, 2); $wait = $buyers->where('status', 'waiting'); $ok = $buyers->where('status', 'approved'); $rest = $buyers->whereNotIn('status', ['waiting', 'approved']);
$ships = \App\Services\TradeSite\TradeSite::SHIPS; $pays = \App\Services\TradeSite\TradeSite::PAYS; $link = session('trade_link'); $mayOwn = \App\Services\TradeSite\TradeSite::owns($site, auth()->user());
$words = ['placed' => 'Order placed', 'packing' => 'Being packed', 'sent' => 'Sent', 'received' => 'Received', 'cancelled' => 'Cancelled'];
$open = $orders->filter(fn ($o) => !in_array(\App\Services\TradeSite\Orders::stage($o), ['received', 'cancelled'], true)); $done = $orders->diffKeys($open);
@endphp
@section('content')
<style>.tw-s{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:6px 22px;margin:10px 0 14px}.tw-s div{overflow-wrap:anywhere}.tw-s span{color:var(--muted,#5b6b7c);display:block;font-size:13px}.tw-x{border-top:1px solid var(--stroke);padding:16px 0}.tw-x:first-of-type{border-top:0;padding-top:4px}.tw-h{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:baseline}.tw-h h3{margin:0}.tw-x form{margin:0}.tw-link{padding:12px;border:1px solid #b9d9f3;border-radius:10px;background:#eef7ff;overflow-wrap:anywhere;margin-top:10px}.tw-x details summary{cursor:pointer;font-weight:700;min-height:44px;display:inline-flex;align-items:center}</style>
<div class="pagehead"><div><h1>Trade website</h1><p class="sub">{{ $site->live_design ? 'Live on '.$site->live_host.'/trade, with Trade design '.$site->live_design.'.' : 'On your test website only. It goes live when the owner presses Go live there.' }}</p></div>
<div class="actions">@if($mayOwn && $url)<a class="btn soft" href="{{ route('ra.phones.trade-website.open', ['to' => 'settings']) }}">Website settings</a><a class="btn" href="{{ route('ra.phones.trade-website.open') }}">Open the website</a>@elseif($url)<a class="btn" href="{{ $url }}" target="_blank" rel="noopener">Open the website</a>@endif</div></div>
@include('ra.phones._nav')
@if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif

<section class="card"><h2>Shops waiting for you ({{ $wait->count() }})</h2><p class="sub">They see your phones without prices until you approve them. {{ $emails ? 'We email them when you do.' : 'No email goes out, so let them know yourself.' }}</p>
@forelse($wait as $b)
<article class="tw-x"><div class="tw-h"><h3>{{ $b->business }}</h3><span class="sub">Applied {{ \Carbon\Carbon::parse($b->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}</span></div>
<div class="tw-s">@foreach(['Name' => $b->contact, 'Phone' => $b->phone, 'Email' => $b->email, 'Shop address' => $b->address, 'Company number' => $b->company_number ?: 'Not given', 'VAT number' => $b->vat_number ?: 'Not given', 'Usually buys' => $b->note ?: 'Not given'] as $k => $v)<div><span>{{ $k }}</span>{{ $v }}</div>@endforeach</div>
<form method="post" action="{{ route('ra.phones.trade-website.shop', $b->id) }}">@csrf
@include('ra.phones._trade-terms', ['b' => $b])
@if($known[$b->id]->isNotEmpty())<div class="field" style="margin-top:12px;max-width:420px"><label for="cu{{ $b->id }}">Already a customer here?</label><select id="cu{{ $b->id }}" name="customer"><option value="">No, add them as a new customer</option>@foreach($known[$b->id] as $c)<option value="{{ $c->id }}">{{ $c->name }}{{ $c->phone ? ', '.$c->phone : '' }}</option>@endforeach</select></div>@endif
<div class="ph-row" style="margin-top:14px"><button class="btn" name="do" value="approve">Approve</button><button class="btn soft" name="do" value="declined" formnovalidate>Turn down</button></div></form></article>
@empty<p>No one is waiting.</p>@endforelse</section>

<section class="card"><h2>Orders from the website</h2><p class="sub">Each one is also in Customer orders. Scan the phones and make the sale there, then mark it here.</p>
@foreach([['open', $open], ['done', $done]] as [$which, $set])
@if($which === 'done' && $set->isNotEmpty())<details class="tw-x"><summary>Received and cancelled ({{ $set->count() }})</summary>@endif
@foreach($set as $o)@php $stage = \App\Services\TradeSite\Orders::stage($o); @endphp
<article class="tw-x"><div class="tw-h"><h3>{{ \App\Services\TradeSite\Orders::ref($o->id) }}, {{ $o->business }}</h3><strong>{{ $stage === 'sent' && $o->ship === 'collect' ? 'Ready to collect' : $words[$stage] }}</strong></div>
<div class="tw-s"><div><span>Ordered</span>{{ \Carbon\Carbon::parse($o->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}</div><div><span>Total</span>{{ $m($o->goods_pence + $o->ship_pence) }}</div><div><span>How they get it</span>{{ $ships[$o->ship] ?? $o->ship }}{{ $o->ship_pence ? ', '.$m($o->ship_pence) : '' }}</div><div><span>Paying</span>{{ $pays[$o->pay] ?? $o->pay }}{{ $o->pay === 'bank' ? ($o->paid_at ? ', money arrived' : ', waiting for the money') : '' }}</div>@if($o->po)<div><span>Their order number</span>{{ $o->po }}</div>@endif<div><span>Phones</span>@foreach(json_decode($o->lines, true) as $l){{ $l['n'] }} x {{ implode(' ', array_filter([$l['name'], $l['st'], $l['col'], $l['g']])) }}, {{ $m($l['p']) }} each<br>@endforeach</div></div>
<form method="post" action="{{ route('ra.phones.trade-website.order', $o->id) }}" class="ph-row">@csrf
<a class="btn soft" href="{{ route('ra.phones.order.show', $o->ra_phone_order_id) }}">Open the order</a>
@if($stage === 'placed')<button class="btn soft" name="do" value="packing">Start packing</button>@endif
@if($o->pay === 'bank' && $stage !== 'cancelled')<button class="btn soft" name="do" value="{{ $o->paid_at ? 'unpaid' : 'paid' }}">{{ $o->paid_at ? 'Money has not arrived' : 'Money has arrived' }}</button>@endif
@if(in_array($stage, ['packing', 'sent'], true))@if($o->ship !== 'collect')<div class="field"><label for="tr{{ $o->id }}">Tracking number</label><input id="tr{{ $o->id }}" name="tracking" maxlength="120" value="{{ $o->tracking }}"></div>@endif<button class="btn" name="do" value="sent">{{ $stage === 'sent' ? 'Save' : ($o->ship === 'collect' ? 'Ready to collect' : 'Mark as sent') }}</button>@endif</form></article>
@endforeach
@if($which === 'done' && $set->isNotEmpty())</details>@endif
@endforeach
@if($orders->isEmpty())<p>No orders yet.</p>@endif</section>

<section class="card"><h2>Approved shops ({{ $ok->count() }})</h2>
@forelse($ok as $b)
<article class="tw-x"><div class="tw-h"><h3>{{ $b->business }}</h3><span class="sub">{{ $b->on_account ? $m($left[$b->id] ?? 0).' credit left of '.$m($b->credit_limit_pence) : 'Pays before you send' }}</span></div>
<div class="tw-s"><div><span>Contact</span>{{ $b->contact }}, {{ $b->phone }}</div><div><span>Email</span>{{ $b->email }}</div><div><span>Last signed in</span>{{ $b->last_seen_at ? \Carbon\Carbon::parse($b->last_seen_at)->timezone('Europe/London')->format('j M Y, H:i') : 'Not since signing up' }}</div></div>
<form method="post" action="{{ route('ra.phones.trade-website.shop', $b->id) }}">@csrf
@include('ra.phones._trade-terms', ['b' => $b])
<div class="ph-row" style="margin-top:14px"><button class="btn" name="do" value="approve">Save</button><button class="btn soft" name="do" value="link" formnovalidate>New password link</button><button class="btn soft" name="do" value="suspended" formnovalidate>Suspend</button></div></form>
@if(($link['id'] ?? 0) === $b->id)<div class="tw-link" role="status"><strong>Send this link to {{ $b->contact }} yourself.</strong> It works once, for {{ config('ra_trade_site.link_hours') }} hours.<br>{{ $link['url'] }}</div>@endif</article>
@empty<p>No approved shops yet.</p>@endforelse</section>

@if($rest->isNotEmpty())<section class="card"><h2>Turned down or suspended</h2>
@foreach($rest as $b)<article class="tw-x"><div class="tw-h"><h3>{{ $b->business }}</h3><span class="sub">{{ $b->status === 'suspended' ? 'Suspended' : 'Turned down' }}</span></div><form method="post" action="{{ route('ra.phones.trade-website.shop', $b->id) }}" style="margin-top:10px">@csrf
@include('ra.phones._trade-terms', ['b' => $b])
<div class="ph-row" style="margin-top:14px"><button class="btn soft" name="do" value="approve">Approve</button></div></form></article>@endforeach</section>@endif
@endsection
