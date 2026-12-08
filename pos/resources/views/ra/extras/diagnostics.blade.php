@extends('ra.layout')
@section('title','Diagnostics import')
@section('topbar','Diagnostics')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Workshop</div><h1>Device diagnostics import</h1><p class="sub">Upload a test report from your diagnostics tool. It is matched to a repair by IMEI or serial number. Check the match and results before attaching.</p></div>
@if($repair)<div class="actions"><a class="btn soft" href="{{ route('ra.repairs.show', $repair->id) }}">Back to repair RA-R{{ $repair->id }}</a></div>@endif</div>
@if($repair)
<div class="card"><h2>Reports on repair RA-R{{ $repair->id }} — {{ trim($repair->device_brand.' '.$repair->device_model) }}</h2>
@forelse($attached as $a)
<details class="retail-details"><summary>{{ $a['source_name'] ?: 'Report' }} · {{ $a['tested_at'] ?: 'test date not given' }} · {{ $a['summary']['passed'] }} passed, {{ $a['summary']['failed'] }} failed{{ $a['summary']['other'] ? ', '.$a['summary']['other'].' other' : '' }}</summary>
<div class="table-wrap"><table><thead><tr><th>Test</th><th>Result</th><th>Detail</th></tr></thead><tbody>@foreach($a['results'] ?? [] as $t)<tr><td>{{ $t['test'] }}</td><td>{{ ucfirst($t['result']) }}</td><td>{{ $t['detail'] ?? '' }}</td></tr>@endforeach</tbody></table></div></details>
@empty<p class="retail-muted">No diagnostics attached yet.</p>@endforelse
</div>
@endif
<div class="card">
<h2>Upload a report</h2>
<form id="dg-upload" class="form-grid" onsubmit="return false">
<div class="field"><label for="dg-branch">Branch *</label><select id="dg-branch" required>@if($branches->count() !== 1)<option value="">Select branch</option>@endif @foreach($branches as $b)<option value="{{ $b->id }}" @selected($repair && (int) $repair->ra_branch_id === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="dg-file">Report file (JSON or CSV, up to 500 KB)</label><input id="dg-file" type="file" accept=".json,.csv,application/json,text/csv"></div>
<div class="field" style="grid-column:1/-1"><label for="dg-text">Or paste the report</label><textarea id="dg-text" rows="4" placeholder='{"imei":"…","tests":[{"test":"Battery","result":"pass"}]}'></textarea><small class="field-help">CSV needs "test" and "result" columns. Uploading the same report again shows the existing import instead of a duplicate.</small></div>
<div class="field"><button class="btn" type="submit">Preview</button></div>
</form>
<p class="tiny" id="dg-status" role="status" aria-live="polite"></p>
</div>
<div class="card" id="dg-preview" hidden>
<h2>Check before attaching</h2>
<div class="retail-stats"><div class="retail-stat"><span>Device</span><strong id="dg-device"></strong></div><div class="retail-stat"><span>IMEI / serial</span><strong id="dg-ident"></strong></div><div class="retail-stat"><span>Results</span><strong id="dg-summary"></strong></div></div>
<div class="table-wrap"><table><thead><tr><th>Test</th><th>Result</th><th>Detail</th></tr></thead><tbody id="dg-results"></tbody></table></div>
<h3>Attach to repair</h3>
<div id="dg-candidates"></div>
<div class="field" id="dg-manual-wrap"><label for="dg-manual">Or enter a repair number</label><input id="dg-manual" inputmode="numeric" value="{{ $repair->id ?? '' }}" placeholder="E.g. 1042"></div>
<label class="check-row" id="dg-confirm-wrap"><input type="checkbox" id="dg-confirm"> I have checked this report belongs to this device even though the IMEI / serial does not match the repair</label>
<div class="quick"><button class="btn" type="button" id="dg-attach">Attach report</button><button class="btn light" type="button" id="dg-discard">Discard</button></div>
<p class="tiny" id="dg-result" role="status" aria-live="polite"></p>
</div>
@csrf
<script>
(() => {
  const token = document.querySelector('input[name=_token]').value, base = @json(url('/pos/diagnostics'));
  const $ = id => document.getElementById(id), esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  let current = null;
  const err = j => (j.errors ? Object.values(j.errors)[0][0] : j.message) || 'That did not work.';
  $('dg-upload').addEventListener('submit', async () => {
    const fd = new FormData(); fd.append('branch_id', $('dg-branch').value);
    if ($('dg-file').files[0]) fd.append('file', $('dg-file').files[0]); else fd.append('report', $('dg-text').value);
    $('dg-status').textContent = 'Reading report…'; $('dg-preview').hidden = true;
    const r = await fetch(base + '/preview', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: fd });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) { $('dg-status').textContent = err(j); return; }
    $('dg-status').textContent = j.status === 'attached' ? 'This report was already attached to repair RA-R' + j.attached_repair_id + '.' : '';
    current = j; $('dg-preview').hidden = false;
    $('dg-device').textContent = j.device_model || 'Not given'; $('dg-ident').textContent = j.device_identifier || 'Not given';
    $('dg-summary').textContent = j.summary.passed + ' passed, ' + j.summary.failed + ' failed';
    $('dg-results').innerHTML = (j.results || []).map(t => '<tr><td>' + esc(t.test) + '</td><td>' + esc(t.result) + '</td><td>' + esc(t.detail) + '</td></tr>').join('');
    const c = j.candidates || [];
    $('dg-candidates').innerHTML = c.length ? c.map((x, i) => '<label class="check-row"><input type="radio" name="dg-repair" value="' + x.id + '"' + ((x.id === j.matched_repair_id || (i === 0 && c.length === 1)) ? ' checked' : '') + '> RA-R' + x.id + ' · ' + esc(x.device) + ' · ' + esc(x.status) + '</label>').join('') + (c.length > 1 ? '<p class="tiny">More than one repair has this IMEI / serial. Choose the right one.</p>' : '')
      : '<p class="retail-warning">No repair at your branches has this IMEI / serial. Enter the repair number below if you are sure, or discard the report.</p>';
  });
  const chosen = () => { const r = document.querySelector('input[name=dg-repair]:checked'); return $('dg-manual').value.trim() || (r ? r.value : ''); };
  $('dg-attach').addEventListener('click', async () => {
    if (!current) return; const id = chosen(); if (!id) { $('dg-result').textContent = 'Choose a repair first.'; return; }
    const r = await fetch(base + '/' + current.import_id + '/attach', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ repair_id: +id, identity_confirmed: $('dg-confirm').checked }) });
    const j = await r.json().catch(() => ({}));
    $('dg-result').textContent = r.ok ? 'Attached to repair RA-R' + j.attached_repair_id + '.' : err(j);
  });
  $('dg-discard').addEventListener('click', async () => {
    if (!current) return;
    const r = await fetch(base + '/' + current.import_id + '/discard', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
    const j = await r.json().catch(() => ({})); $('dg-result').textContent = r.ok ? 'Report discarded.' : err(j); if (r.ok) $('dg-preview').hidden = true;
  });
})();
</script>
@endsection
