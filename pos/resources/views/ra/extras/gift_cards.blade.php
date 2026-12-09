@extends('ra.layout')
@section('title','Gift cards')
@section('topbar','Gift cards')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => ''])
@php $methodLabels = ['cash' => 'Cash', 'card_recorded' => 'Card — recorded', 'bank_transfer_recorded' => 'Bank transfer — recorded']; @endphp
<div class="pagehead"><div><div class="eyebrow">Shop counter</div><h1>Gift cards</h1><p class="sub">Sell a new card, check a balance or add money to an existing card. Customers spend cards at checkout.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.checkout') }}">Back to checkout</a></div></div>
<div class="retail-checkout-grid">
<div class="card">
<h2>Sell a new card</h2>
<form id="gc-issue" method="POST" action="{{ route('ra.gift-cards.issue') }}" data-idempotent>@csrf
<div class="form-grid">
<div class="field"><label for="gc-branch">Branch *</label><select id="gc-branch" name="branch_id" required>@if($branches->count() !== 1)<option value="">Select branch</option>@endif @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="gc-amount">Amount (£) *</label><input id="gc-amount" name="amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" required placeholder="20.00"></div>
<div class="field"><label for="gc-method">Paid by *</label><select id="gc-method" name="method" required>@foreach($methods as $m)<option value="{{ $m }}">{{ $methodLabels[$m] ?? $m }}</option>@endforeach</select></div>
<div class="field"><label for="gc-expires">Expires on (optional)</label><input id="gc-expires" name="expires_on" type="date" min="{{ now()->addDay()->toDateString() }}"></div>
<div class="field"><label for="gc-customer">Customer (optional)</label><select id="gc-customer" name="customer_id"><option value="">No customer</option>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }} — {{ $c->phone }}</option>@endforeach</select></div>
<div class="field"><label for="gc-code">Card code (optional)</label><input id="gc-code" name="code" maxlength="40" autocomplete="off" placeholder="Leave blank to create one"><small class="field-help">Scan a pre-printed card, or leave blank and a code is created.</small></div>
</div>
<button class="btn" type="submit">Sell card</button> <span class="tiny" data-status role="status" aria-live="polite"></span>
</form>
<div id="gc-new" class="retail-next-step" hidden><h3>Card ready</h3><p>Code: <strong id="gc-new-code" style="font-family:monospace;font-size:18px;letter-spacing:1px"></strong></p><p class="tiny">Write this code on the card or give it to the customer now. For security it is not shown again.</p><p id="gc-new-balance"></p></div>
<hr class="separator">
<h2>Check or top up a card</h2>
<form id="gc-find" class="form-grid" onsubmit="return false"><div class="field"><label for="gc-find-code">Card code</label><input id="gc-find-code" maxlength="40" autocomplete="off" placeholder="Scan or type the card code"></div><div class="field"><label>&nbsp;</label><button class="btn soft" type="submit">Check balance</button></div></form>
<p class="tiny" id="gc-find-status" role="status" aria-live="polite"></p>
<div id="gc-card" class="panel" style="padding:16px;margin:12px 0" hidden>
<div class="retail-stats"><div class="retail-stat"><span>Card</span><strong id="gc-card-last4"></strong></div><div class="retail-stat"><span>Balance</span><strong id="gc-card-balance"></strong></div><div class="retail-stat"><span>Status</span><strong id="gc-card-status"></strong></div></div>
<form id="gc-reload" method="POST" data-idempotent>@csrf
<h3>Add money</h3>
<div class="form-grid">
<div class="field"><label for="gc-reload-branch">Branch *</label><select id="gc-reload-branch" name="branch_id" required>@if($branches->count() !== 1)<option value="">Select branch</option>@endif @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="gc-reload-amount">Amount (£) *</label><input id="gc-reload-amount" name="amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" required></div>
<div class="field"><label for="gc-reload-method">Paid by *</label><select id="gc-reload-method" name="method">@foreach($methods as $m)<option value="{{ $m }}">{{ $methodLabels[$m] ?? $m }}</option>@endforeach</select></div>
</div>
<button class="btn soft" type="submit">Add money</button> <span class="tiny" data-status role="status" aria-live="polite"></span>
</form>
@if($role === 'owner')
<form id="gc-void" method="POST" style="margin-top:24px;padding-top:16px;border-top:1px solid #e3eaf2">@csrf
<h3>Cancel card</h3>
<div class="field"><label for="gc-void-reason">Reason *</label><input id="gc-void-reason" name="reason" maxlength="255" required placeholder="E.g. reported lost"></div>
<button class="btn danger small" type="submit">Cancel this card</button> <span class="tiny" data-status role="status" aria-live="polite"></span>
<p class="tiny">A cancelled card cannot be spent or topped up. Its history is kept.</p>
</form>
@endif
</div>
</div>
<aside class="card" aria-label="Recent cards">
<h2>Recent cards</h2>
@if(in_array($role, ['owner','manager'], true))
<div class="table-wrap"><table><thead><tr><th>Card</th><th>Balance</th><th>Status</th></tr></thead><tbody>
@forelse($recent as $c)<tr><td>…{{ $c->code_last4 }}</td><td>£{{ number_format($c->balance_pence/100,2) }}</td><td>{{ ucfirst($c->status) }}{{ $c->expires_on ? ' (to '.$c->expires_on.')' : '' }}</td></tr>
@empty<tr><td colspan="3" class="empty">No gift cards yet.</td></tr>@endforelse
</tbody></table></div>
@else
<p class="retail-muted">Ask a manager or owner for the list of cards.</p>
@endif
</aside>
</div>
@include('ra.partials.json_form')
<script>
(() => {
  const money = p => '£' + (p / 100).toFixed(2);
  raJsonForm(document.getElementById('gc-issue'), (j, form) => {
    document.getElementById('gc-new').hidden = false;
    document.getElementById('gc-new-code').textContent = j.code ? j.code.replace(/(.{4})(?=.)/g, '$1 ') : 'Already issued — code shown only the first time';
    document.getElementById('gc-new-balance').textContent = 'Balance: ' + money(j.balance_pence);
    form.reset();
  });
  const box = document.getElementById('gc-card'), status = document.getElementById('gc-find-status');
  const base = @json(url('/pos/gift-cards'));
  const show = c => {
    box.hidden = false;
    document.getElementById('gc-card-last4').textContent = '…' + c.code_last4;
    document.getElementById('gc-card-balance').textContent = money(c.balance_pence);
    document.getElementById('gc-card-status').textContent = c.usable ? 'Active' : (c.status === 'active' ? 'Expired' : c.status.charAt(0).toUpperCase() + c.status.slice(1));
    document.getElementById('gc-reload').action = base + '/' + c.id + '/reload';
    const v = document.getElementById('gc-void'); if (v) v.action = base + '/' + c.id + '/void';
  };
  document.getElementById('gc-find').addEventListener('submit', async () => {
    const code = document.getElementById('gc-find-code').value.trim(); box.hidden = true;
    if (!code) { status.textContent = 'Enter the card code first.'; return; }
    status.textContent = 'Checking…';
    const r = await fetch(base + '/lookup?code=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({}));
    if (r.status === 404) { status.textContent = 'No gift card found with that code.'; return; }
    if (!r.ok) { status.textContent = j.message || 'The card could not be checked.'; return; }
    status.textContent = ''; show(j);
  });
  raJsonForm(document.getElementById('gc-reload'), j => { show(j); });
  const v = document.getElementById('gc-void');
  if (v) raJsonForm(v, j => { show(j); });
})();
</script>
@endsection
