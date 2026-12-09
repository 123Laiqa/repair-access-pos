@extends('ra.layout')
@section('title','Customer signature')
@section('topbar','Customer signature')
@section('content')
@php $statusLabels = ['pending' => 'Waiting for customer', 'signed' => 'Signed', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'stale' => 'Out of date (quote changed)']; @endphp
<div class="pagehead"><div><div class="eyebrow">Repair RA-R{{ $repair->id }}</div><h1>Customer signature</h1><p class="sub">{{ trim($repair->device_brand.' '.$repair->device_model) }}. Send the latest quote to a paired display at this branch for the customer to read and sign.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.repairs.show', $repair->id) }}">Back to repair</a></div></div>
<div class="card">
@if(!$quote)
<p class="retail-warning">This repair has no quote yet. Create the quote first, then send it for signature.</p>
@elseif($displays->isEmpty())
<p class="retail-warning">No display is paired at this repair's branch. @if(in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.displays.index') }}">Pair a display</a>.@else Ask a manager to pair one.@endif</p>
@else
<div class="retail-stats"><div class="retail-stat"><span>Quote version</span><strong>{{ $quote->version }}</strong></div><div class="retail-stat"><span>Amount</span><strong>£{{ number_format($quote->amount_pence / 100, 2) }}</strong></div><div class="retail-stat"><span>Quote status</span><strong>{{ ucfirst(str_replace('_', ' ', $quote->status)) }}</strong></div></div>
<p class="tiny">{{ \Illuminate\Support\Str::limit($quote->description, 300) }}</p>
<form id="sg-send" method="POST" action="{{ route('ra.displays.signatures.request') }}" class="form-grid">@csrf
<input type="hidden" name="repair_id" value="{{ $repair->id }}"><input type="hidden" name="quote_version_id" value="{{ $quote->id }}">
<div class="field"><label for="sg-display">Display</label><select id="sg-display" name="display_id">@foreach($displays as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
<div class="field"><label>&nbsp;</label><button class="btn" type="submit">Send to display</button></div>
<p class="tiny" data-status role="status" aria-live="polite"></p>
</form>
@endif
</div>
<div class="card" id="sg-live" hidden><h2>Waiting for the customer</h2><p id="sg-live-status" role="status" aria-live="polite"></p><img id="sg-live-img" alt="Customer signature" hidden style="max-width:360px;border:1px solid #dce8f4;border-radius:8px;background:#fff">
<form id="sg-cancel" method="POST">@csrf<button class="btn light small" type="submit">Cancel request</button><span class="tiny" data-status></span></form></div>
<div class="card"><h2>Signature history</h2>
<div class="table-wrap"><table><thead><tr><th>Request</th><th>Quote</th><th>Status</th><th>Signed by</th></tr></thead><tbody>
@forelse($recent as $s)@php $st = $s->status === 'pending' && now()->gte($s->expires_at) ? 'expired' : $s->status; @endphp<tr><td>#{{ $s->id }}</td><td>v{{ $s->quote_version }} · £{{ number_format($s->amount_pence / 100, 2) }}</td><td>{{ $statusLabels[$st] ?? ucfirst($st) }}</td><td>{{ $s->signed_name ? $s->signed_name.' · '.\Carbon\Carbon::parse($s->signed_at)->format('j M Y H:i') : '—' }}</td></tr>
@empty<tr><td colspan="4" class="empty">No signature requests yet.</td></tr>@endforelse
</tbody></table></div></div>
@include('ra.partials.json_form')
<script>
(() => {
  const labels = @json($statusLabels), base = @json(url('/pos/customer-displays/signatures'));
  let timer = null;
  const watch = id => {
    const box = document.getElementById('sg-live'), st = document.getElementById('sg-live-status'), img = document.getElementById('sg-live-img');
    box.hidden = false; document.getElementById('sg-cancel').action = base + '/' + id + '/cancel';
    const tick = async () => {
      const r = await fetch(base + '/' + id, { headers: { Accept: 'application/json' } }); const j = await r.json().catch(() => ({}));
      if (!r.ok) { st.textContent = j.message || 'Could not read the request.'; return; }
      st.textContent = labels[j.status] || j.status;
      if (j.status !== 'pending') { clearInterval(timer); document.getElementById('sg-cancel').hidden = true; }
      if (j.status === 'signed') { st.textContent = 'Signed by ' + (j.signed_name || 'the customer') + '.'; if (j.signature_png) { img.src = j.signature_png.startsWith('data:') ? j.signature_png : 'data:image/png;base64,' + j.signature_png; img.hidden = false; } }
    };
    tick(); timer = setInterval(tick, 3000);
  };
  const send = document.getElementById('sg-send'); if (send) raJsonForm(send, j => watch(j.request_id));
  raJsonForm(document.getElementById('sg-cancel'), () => { clearInterval(timer); document.getElementById('sg-live-status').textContent = 'Cancelled.'; });
})();
</script>
@endsection
