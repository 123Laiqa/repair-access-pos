@extends('ra.layout')
@section('title','Keep it free')
@section('topbar','Keep it free')
@section('content')
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>Keep it free</h1>
<p class="muted">One switch for every Repair Access subscription and paid service while we test with real shops.</p></div></div>
@if($on)
<div class="alert success" data-keep-free="on"><strong>Keep it free is ON.</strong> Nothing is charged: POS and website subscriptions, the signup card step, monthly statements, store products, themes, Growth Centre, marketing and mailboxes. Every paid feature can still be used.</div>
@else
<div class="alert danger" data-keep-free="off"><strong>Keep it free is OFF.</strong> Normal prices apply and switched-on payments can charge.</div>
@endif
<div class="card"><h2>While it is on</h2>
<ul>
<li>Subscription collections and renewals are skipped for every shop, including trials.</li>
<li>New shops sign up without entering a card.</li>
<li>Store products and theme designs are switched on at £0. Marketing items don't use the marketing balance, and Marketing Studio works for every shop.</li>
<li>Statements can't be paid by card, and Growth Centre choices are saved without a checkout.</li>
<li>Mailboxes stay free.</li>
<li>Every shop gets the website licence free, and the public pricing page says so. Shops that join while this is on keep that licence for good.</li>
</ul>
<p class="muted">When you switch it off, the normal prices apply from then on. Shops that signed up while it was on have no card saved yet and will be asked for one at their next payment.</p>
<table class="table"><thead><tr><th>Given free so far</th><th>Count</th></tr></thead><tbody>
@foreach($given as $label => $n)<tr><td>{{ $label }}</td><td>{{ $n }}</td></tr>@endforeach
</tbody></table></div>
<div class="card"><form method="POST" action="{{ route('ra.admin.keep-free.save') }}">@csrf
@if($on)
<input type="hidden" name="keep_free" value="0">
<label for="kf-confirm">To switch it off and start charging, type START CHARGING</label>
<input id="kf-confirm" name="confirm" autocomplete="off">
@error('confirm')<p style="color:#b42318">{{ $message }}</p>@enderror
<p><button class="btn danger" type="submit">Switch Keep it free off</button></p>
@else
<input type="hidden" name="keep_free" value="1">
<p><button class="btn primary" type="submit">Switch Keep it free on</button></p>
@endif
</form></div>
@endsection
