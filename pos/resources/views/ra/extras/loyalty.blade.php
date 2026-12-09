@extends('ra.layout')
@section('title','Loyalty points')
@section('topbar','Loyalty points')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => ''])
@php $canEdit = $role === 'owner'; $typeLabels = ['earn' => 'Earned', 'redeem' => 'Spent', 'adjust' => 'Adjusted', 'reverse' => 'Taken back (refund)', 'restore' => 'Given back (refund)']; @endphp
<div class="pagehead"><div><div class="eyebrow">Customers</div><h1>Loyalty points</h1><p class="sub">Customers earn points on what they pay for and can spend them at checkout. Points paid for by points do not earn more points.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.checkout') }}">Back to checkout</a></div></div>
<div class="retail-checkout-grid">
<div class="card">
<h2>Rules</h2>
<form id="ly-settings" method="POST" action="{{ route('ra.loyalty.settings.save') }}">@csrf
<fieldset @disabled(!$canEdit) style="border:0;padding:0;margin:0">
<div class="form-grid">
<div class="field"><label for="ly-earn">Points earned per £1 paid *</label><input id="ly-earn" name="points_per_pound" type="number" min="0" max="1000" required value="{{ $settings['points_per_pound'] }}"><small class="field-help">0 stops new points being earned. Existing points stay.</small></div>
<div class="field"><label for="ly-value">Value of 1 point (pence) *</label><input id="ly-value" name="point_value_pence" type="number" min="1" max="1000" required value="{{ $settings['point_value_pence'] }}"></div>
<div class="field"><label for="ly-min">Fewest points a customer can spend *</label><input id="ly-min" name="min_redeem_points" type="number" min="1" max="1000000" required value="{{ $settings['min_redeem_points'] }}"></div>
</div>
<p class="tiny" id="ly-example"></p>
@if($canEdit)<button class="btn" type="submit">Save rules</button> <span class="tiny" data-status role="status" aria-live="polite"></span>@endif
</fieldset>
@unless($canEdit)<p class="tiny">Only the shop owner can change these rules.</p>@endunless
</form>
</div>
<div class="card">
<h2>Customer points</h2>
<div class="field"><label for="ly-customer">Customer</label><select id="ly-customer"><option value="">Choose a customer</option>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }} — {{ $c->phone }}</option>@endforeach</select></div>
<p class="tiny" id="ly-status" role="status" aria-live="polite"></p>
<div id="ly-detail" hidden>
<div class="retail-stats"><div class="retail-stat"><span>Points</span><strong id="ly-points"></strong></div><div class="retail-stat"><span>Worth</span><strong id="ly-worth"></strong></div><div class="retail-stat"><span>Can spend now</span><strong id="ly-can"></strong></div></div>
<div class="table-wrap"><table><thead><tr><th>When</th><th>What</th><th>Points</th><th>Sale</th></tr></thead><tbody id="ly-history"></tbody></table></div>
@if($canEdit)
<form id="ly-adjust" method="POST" data-idempotent>@csrf
<h3>Correct points</h3>
<div class="form-grid"><div class="field"><label for="ly-adj-points">Points to add (use minus to remove) *</label><input id="ly-adj-points" name="points" type="number" required></div>
<div class="field"><label for="ly-adj-reason">Reason *</label><input id="ly-adj-reason" name="reason" maxlength="255" required></div></div>
<button class="btn soft" type="submit">Save correction</button> <span class="tiny" data-status role="status" aria-live="polite"></span>
</form>
@endif
</div>
</div>
</div>
@include('ra.partials.json_form')
<script>
(() => {
  const money = p => '£' + (p / 100).toFixed(2);
  const earn = document.getElementById('ly-earn'), val = document.getElementById('ly-value'), min = document.getElementById('ly-min'), ex = document.getElementById('ly-example');
  const example = () => { const e = +earn.value || 0, v = +val.value || 0, m = +min.value || 0;
    ex.textContent = 'Example: a £20 sale earns ' + (20 * e) + ' points. ' + m + ' points are worth ' + money(m * v) + '.'; };
  [earn, val, min].forEach(i => i.addEventListener('input', example)); example();
  const s = document.getElementById('ly-settings'); if (s.querySelector('button[type=submit]')) raJsonForm(s);
  const labels = @json($typeLabels), base = @json(url('/pos/loyalty/customers')), sales = @json(url('/pos/sales'));
  const sel = document.getElementById('ly-customer'), st = document.getElementById('ly-status'), detail = document.getElementById('ly-detail');
  const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const load = async () => {
    detail.hidden = true; if (!sel.value) { st.textContent = ''; return; }
    st.textContent = 'Loading…';
    const r = await fetch(base + '/' + sel.value, { headers: { Accept: 'application/json' } }); const j = await r.json().catch(() => ({}));
    if (!r.ok) { st.textContent = j.message || 'Points could not be loaded.'; return; }
    st.textContent = ''; detail.hidden = false;
    document.getElementById('ly-points').textContent = j.points; document.getElementById('ly-worth').textContent = money(j.value_pence);
    document.getElementById('ly-can').textContent = j.can_redeem ? 'Yes' : 'Not yet';
    document.getElementById('ly-history').innerHTML = j.entries.length ? j.entries.map(e => '<tr><td>' + esc((e.created_at || '').slice(0, 16)) + '</td><td>' + esc(labels[e.type] || e.type) + (e.note ? ' — ' + esc(e.note) : '') + '</td><td>' + (e.points > 0 ? '+' : '') + e.points + '</td><td>' + (e.ra_sale_id ? '<a href="' + sales + '/' + e.ra_sale_id + '">#' + e.ra_sale_id + '</a>' : '—') + '</td></tr>').join('') : '<tr><td colspan="4" class="empty">No points activity yet.</td></tr>';
    const adj = document.getElementById('ly-adjust'); if (adj) adj.action = base + '/' + sel.value + '/adjust';
  };
  sel.addEventListener('change', load);
  const adj = document.getElementById('ly-adjust'); if (adj) raJsonForm(adj, (j, f) => { f.reset(); load(); });
})();
</script>
@endsection
