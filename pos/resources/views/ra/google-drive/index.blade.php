@extends('ra.layout')
@section('title', 'Google Drive and Sheets')
@section('topbar', 'Google Drive and Sheets')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Integrations</div><h1>Google Drive and Sheets</h1>
<p class="sub">Keep your prices, stock and reports in Google Sheets in your own Google Drive. Edits and new rows in the sheets update the POS within a few minutes. The POS can only open the files it made and photos you pick, not the rest of your Drive.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif

@if(!$c)
<div class="card"><h2>Connect</h2>
@if(!$configured)<p>Google sign-in is not set up on the server yet. It will be available here once it is.</p>
@elseif($isOwner)
<form method="POST" action="{{ route('ra.google-drive.connect') }}" class="form-grid">@csrf
<label>Folder name in your Drive<input name="folder" maxlength="80" required value="{{ old('folder', 'Repair Access POS') }}"></label>
<div><button class="btn" type="submit">Connect Google Drive</button></div></form>
<p class="tiny">The POS makes this folder with Repair Prices, Stock and Stock Images inside, plus a shortcut to your view-only Reports.</p>
@else<p>Ask the shop owner to connect Google Drive.</p>@endif
</div>
@else
<div class="card"><h2>Connected</h2>
<p>{{ $c->account_email ?: 'Google account' }} · folder <b>{{ $c->folder_name }}</b>
@if($c->folder_id) · <a href="https://drive.google.com/drive/folders/{{ rawurlencode($c->folder_id) }}" target="_blank" rel="noopener">Open folder</a>@endif</p>
<p>@foreach($files as $area => $id)<a class="btn light small" href="https://docs.google.com/spreadsheets/d/{{ rawurlencode($id) }}/edit" target="_blank" rel="noopener">{{ \App\Services\RaGoogleDrive::FILES[$area][1] ?? $area }}</a> @endforeach
@if(!empty($folders['images']))<a class="btn light small" href="https://drive.google.com/drive/folders/{{ rawurlencode($folders['images']) }}" target="_blank" rel="noopener">Stock Images folder</a>@endif</p>
<p class="tiny">Last read {{ $c->last_sync_at ? \Illuminate\Support\Carbon::parse($c->last_sync_at)->diffForHumans() : 'not yet' }}.@if($c->last_error) <b>Last problem:</b> {{ $c->last_error }}@endif</p>
<form method="POST" action="{{ route('ra.google-drive.sync') }}" style="display:inline">@csrf<button class="btn" type="submit">Sync now</button></form>
<form method="POST" action="{{ route('ra.google-drive.refresh') }}" style="display:inline">@csrf<button class="btn light" type="submit">Rewrite sheets from the POS</button></form>
@if($isOwner)<form method="POST" action="{{ route('ra.google-drive.disconnect') }}" style="display:inline" onsubmit="return confirm('Disconnect Google Drive? The sheets stay in your Drive.')">@csrf<button class="btn light" type="submit">Disconnect</button></form>@endif
</div>

<div class="card"><h2>How it works</h2><ul>
<li><b>Repair prices</b>: change a price or "Ask for quote", or add a row (brand, model, repair, price) for a model already in your POS.</li>
@if(\App\Services\DevicePrices\RaDevicePriceSheet::on((int) auth()->user()->ra_shop_id))<li><b>Buy and sell prices</b>: change a Sell price (you pay the customer) or a Buy price (the customer pays you). Each model with a price is listed. To add one, write the brand, model, memory, condition and price on a new row. Rows you delete come back; the POS keeps its prices.</li>@endif
<li><b>Stock</b>: change a price or quantity, or add a row (branch, SKU, name, price, quantity). A new SKU becomes a new item.</li>
<li>Checks: a price that is not a number is rejected. A price set to £0, above £{{ number_format(config('ra_google_drive.max_price_pence') / 100) }}, or changed more than {{ config('ra_google_drive.jump_factor') }} times, and a big jump in stock, wait for your approval below.</li>
<li><b>Deleting a repair or stock row never removes anything straight away.</b> It is flagged below; approve it to remove the item from the POS.</li>
<li><b>Reports</b> (sales, repairs, stock value, staff commissions) are kept by Repair Access and shared with your Google account as view only; a "Reports" shortcut is in your folder. They update every hour, and past months are kept in monthly folders.</li>
<li>The last column of each sheet shows what the POS did with each row.</li></ul></div>

@if($photos)
<div class="card"><h2>Stock photos</h2>
<p>Put photos in the <b>Stock Images</b> folder named by SKU or barcode: <code>12345.jpg</code>, more of the same item as <code>12345-2.jpg</code>. Then pick them here. Photos are stored on Repair Access image storage, not in the POS.</p>
@if(session('photo_problems'))<div class="alert error">@foreach(session('photo_problems') as $pr)<div>{{ $pr }}</div>@endforeach</div>@endif
<form id="gd-photos" method="POST" action="{{ route('ra.google-drive.photos') }}">@csrf</form>
<button class="btn" type="button" id="gd-pick">Import photos from Drive</button> <span id="gd-pick-msg" class="tiny"></span>
<script src="https://apis.google.com/js/api.js"></script>
<script>
document.getElementById('gd-pick').addEventListener('click', async function () {
  const msg = document.getElementById('gd-pick-msg');
  msg.textContent = 'Opening Google…';
  const r = await fetch(@json(route('ra.google-drive.picker')), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
  const cfg = await r.json();
  if (!r.ok) { msg.textContent = cfg.message || 'Google Drive is not available.'; return; }
  gapi.load('picker', function () {
    const view = new google.picker.DocsView(google.picker.ViewId.DOCS_IMAGES).setIncludeFolders(true);
    if (cfg.folder) view.setParent(cfg.folder);
    new google.picker.PickerBuilder().addView(view).enableFeature(google.picker.Feature.MULTISELECT_ENABLED)
      .setOAuthToken(cfg.token).setDeveloperKey(cfg.key).setAppId(cfg.app)
      .setCallback(function (d) {
        if (d.action !== google.picker.Action.PICKED) { if (d.action === google.picker.Action.CANCEL) msg.textContent = ''; return; }
        const f = document.getElementById('gd-photos');
        d.docs.slice(0, 50).forEach(function (doc) { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'files[]'; i.value = doc.id; f.appendChild(i); });
        msg.textContent = 'Importing ' + Math.min(d.docs.length, 50) + ' photo(s)…';
        f.submit();
      }).build().setVisible(true);
  });
});
</script></div>
@endif

<div class="card"><h2>Waiting for approval ({{ count($held) }})</h2><div class="table-wrap"><table><thead><tr><th>Sheet</th><th>Item</th><th>POS now</th><th>Sheet says</th><th>Why</th><th></th></tr></thead><tbody>
@forelse($held as $h)<tr><td>{{ $h->area === 'devices' ? 'Buy and sell' : ucfirst($h->area) }}</td><td>{{ $h->label }}</td>
<td>{{ in_array($h->field, ['price', 'sell', 'buy'], true) ? ((string) $h->old_value === '' ? 'No price' : '£'.number_format((int) $h->old_value / 100, 2)) : ($h->field === 'delete' ? 'Listed' : $h->old_value) }}</td>
<td>{{ in_array($h->field, ['price', 'sell', 'buy'], true) ? '£'.number_format((int) $h->new_value / 100, 2) : ($h->field === 'delete' ? 'Row deleted' : $h->new_value) }}</td><td>{{ $h->reason }}</td>
<td><form method="POST" action="{{ route('ra.google-drive.decide', $h->id) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="approve"><button class="btn small" type="submit">{{ $h->field === 'delete' ? 'Approve delete' : 'Approve' }}</button></form>
<form method="POST" action="{{ route('ra.google-drive.decide', $h->id) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="dismiss"><button class="btn light small" type="submit">Dismiss</button></form></td></tr>
@empty<tr><td colspan="6">Nothing waiting.</td></tr>@endforelse
</tbody></table></div></div>

<div class="card"><h2>Changes from sheets</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Sheet</th><th>Item</th><th>Change</th><th>Result</th></tr></thead><tbody>
@forelse($log as $l)<tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M H:i') }}</td><td>{{ $l->area === 'devices' ? 'Buy and sell' : ucfirst($l->area) }}</td><td>{{ $l->label }}</td>
<td>{{ $l->field }}: @if(in_array($l->field, ['sell', 'buy'], true)){{ $l->old_value ? '£'.number_format((int) $l->old_value / 100, 2) : '—' }} → {{ ctype_digit((string) $l->new_value) ? '£'.number_format((int) $l->new_value / 100, 2) : $l->new_value }}@else {{ $l->old_value ?? '—' }} → {{ $l->new_value }}@endif</td><td>{{ ucfirst($l->status) }}{{ $l->reason ? ' · '.$l->reason : '' }}</td></tr>
@empty<tr><td colspan="5">No changes yet.</td></tr>@endforelse
</tbody></table></div></div>
@endif
@endsection
