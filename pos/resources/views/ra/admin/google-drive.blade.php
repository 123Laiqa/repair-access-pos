@extends('ra.layout')
@section('title', 'Google Drive reports')
@section('topbar', 'Google Drive reports')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Google Drive reports</h1>
<p class="sub">Shops' report sheets (sales, repairs, stock value, staff commissions) are kept in Repair Access's own Google account and shared with each shop's Google account as view only, so shops cannot edit them. Repair prices and stock stay in each shop's own Drive.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Repair Access Google account</h2>
@if($c)<p>Connected as <b>{{ $c->account_email ?: 'Google account' }}</b>.@if($c->folder_id) <a href="https://drive.google.com/drive/folders/{{ rawurlencode($c->folder_id) }}" target="_blank" rel="noopener">Open the reports folder</a>@endif</p>
<form method="POST" action="{{ route('ra.admin.google-drive.disconnect') }}" onsubmit="return confirm('Disconnect? Reports stop updating.')">@csrf<button class="btn light" type="submit">Disconnect</button></form>
@elseif(!$configured)<p>Google sign-in is not set up on the server yet.</p>
@else<form method="POST" action="{{ route('ra.admin.google-drive.connect') }}">@csrf<button class="btn" type="submit">Connect the Repair Access Google account</button></form>
<p class="tiny">Use the Repair Access company Google account. Report sheets are small, so they use very little storage.</p>@endif</div>
<div class="card"><h2>Shops connected ({{ count($shops) }})</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Google account</th><th>Reports shared</th><th>Last read</th><th>Problem</th></tr></thead><tbody>
@forelse($shops as $s)@php($m = json_decode((string) $s->sheets, true) ?: [])<tr><td>{{ $s->name }}</td><td>{{ $s->account_email ?: '—' }}</td><td>{{ !empty($m['reports']['permission']) ? 'Yes, view only' : 'Not yet' }}</td>
<td>{{ $s->last_sync_at ? \Illuminate\Support\Carbon::parse($s->last_sync_at)->diffForHumans() : '—' }}</td><td>{{ $s->last_error ?: '' }}</td></tr>
@empty<tr><td colspan="5">No shop has connected Google Drive yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
