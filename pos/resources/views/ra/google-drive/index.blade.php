@extends('ra.layout')
@section('title', 'Google Drive and Sheets')
@section('topbar', 'Google Drive and Sheets')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Integrations</div><h1>Google Drive and Sheets</h1>
<p class="sub">Keep your prices, products, stock and reports in Google Sheets in your own Google Drive. Edit repair and product prices in the sheet and the POS updates within a few minutes. The POS can only open the files it made, not the rest of your Drive.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif

@if(!$c)
<div class="card"><h2>Connect</h2>
@if(!$configured)<p>Google sign-in is not set up on the server yet. It will be available here once it is.</p>
@elseif($isOwner)
<form method="POST" action="{{ route('ra.google-drive.connect') }}" class="form-grid">@csrf
<label>Folder name in your Drive<input name="folder" maxlength="80" required value="{{ old('folder', 'Repair Access POS') }}"></label>
<div><button class="btn" type="submit">Connect Google Drive</button></div></form>
<p class="tiny">The POS makes this folder with four sheets inside: Prices, Products, Stock and Reports.</p>
@else<p>Ask the shop owner to connect Google Drive.</p>@endif
</div>
@else
<div class="card"><h2>Connected</h2>
<p>{{ $c->account_email ?: 'Google account' }} · folder <b>{{ $c->folder_name }}</b>
@if($c->folder_id) · <a href="https://drive.google.com/drive/folders/{{ rawurlencode($c->folder_id) }}" target="_blank" rel="noopener">Open folder</a>@endif</p>
<p>@foreach($sheets as $area => $id)<a class="btn light small" href="https://docs.google.com/spreadsheets/d/{{ rawurlencode($id) }}/edit" target="_blank" rel="noopener">{{ \App\Services\RaGoogleDrive::AREAS[$area] ?? $area }}</a> @endforeach</p>
<p class="tiny">Last read {{ $c->last_sync_at ? \Illuminate\Support\Carbon::parse($c->last_sync_at)->diffForHumans() : 'not yet' }}.@if($c->last_error) <b>Last problem:</b> {{ $c->last_error }}@endif</p>
<form method="POST" action="{{ route('ra.google-drive.sync') }}" style="display:inline">@csrf<button class="btn" type="submit">Sync now</button></form>
<form method="POST" action="{{ route('ra.google-drive.refresh') }}" style="display:inline">@csrf<button class="btn light" type="submit">Rewrite sheets from the POS</button></form>
@if($isOwner)<form method="POST" action="{{ route('ra.google-drive.disconnect') }}" style="display:inline" onsubmit="return confirm('Disconnect Google Drive? The sheets stay in your Drive.')">@csrf<button class="btn light" type="submit">Disconnect</button></form>@endif
</div>

<div class="card"><h2>How edits work</h2><ul>
<li><b>Prices</b> and <b>Products</b>: change the price (and "Ask for quote" yes or no). Checked prices update the POS. A price that is not a number is rejected; one set to £0, above £{{ number_format(config('ra_google_drive.max_price_pence') / 100) }}, or changed more than {{ config('ra_google_drive.jump_factor') }} times waits for your approval below.</li>
<li><b>Stock</b>: change the quantity. Every stock change waits for your approval below before the count changes.</li>
<li>New rows, deleted rows and name changes are not copied into the POS. Add new items in the POS; they appear in the sheet after "Rewrite sheets".</li>
<li>The last column of each sheet shows what the POS did with your edit.</li></ul></div>

<div class="card"><h2>Waiting for approval ({{ count($held) }})</h2><div class="table-wrap"><table><thead><tr><th>Sheet</th><th>Item</th><th>POS now</th><th>Sheet says</th><th>Why</th><th></th></tr></thead><tbody>
@forelse($held as $h)<tr><td>{{ ucfirst($h->area) }}</td><td>{{ $h->label }}</td>
<td>{{ $h->field === 'price' ? '£'.number_format((int) $h->old_value / 100, 2) : $h->old_value }}</td>
<td>{{ $h->field === 'price' ? '£'.number_format((int) $h->new_value / 100, 2) : $h->new_value }}</td><td>{{ $h->reason }}</td>
<td><form method="POST" action="{{ route('ra.google-drive.decide', $h->id) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="approve"><button class="btn small" type="submit">Approve</button></form>
<form method="POST" action="{{ route('ra.google-drive.decide', $h->id) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="dismiss"><button class="btn light small" type="submit">Dismiss</button></form></td></tr>
@empty<tr><td colspan="6">Nothing waiting.</td></tr>@endforelse
</tbody></table></div></div>

<div class="card"><h2>Changes from sheets</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Sheet</th><th>Item</th><th>Change</th><th>Result</th></tr></thead><tbody>
@forelse($log as $l)<tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M H:i') }}</td><td>{{ ucfirst($l->area) }}</td><td>{{ $l->label }}</td>
<td>{{ $l->field }}: {{ $l->old_value ?? '—' }} → {{ $l->new_value }}</td><td>{{ ucfirst($l->status) }}{{ $l->reason ? ' · '.$l->reason : '' }}</td></tr>
@empty<tr><td colspan="5">No changes yet.</td></tr>@endforelse
</tbody></table></div></div>
@endif
@endsection
