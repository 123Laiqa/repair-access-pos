@extends('ra.layout')
@section('title', 'Catalogue Sprint K01–K10')
@section('topbar', 'Catalogue Sprint Review')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE OPERATIONS</div><h1>K01–K10 Sprint Review</h1><p class="sub">Ten existing catalogue features, one owner/manager workbench. Route and table checks are diagnostics, not completion certificates.</p></div></div>
<div class="panel"><div class="panel-body"><p><strong>READ ONLY.</strong> This screen does not create, edit, restore, purge, or change any catalogue data. Open the existing feature and complete the acceptance check before marking it done.</p>
<div style="overflow-x:auto"><table class="table"><thead><tr><th>Module</th><th>Feature</th><th>Route</th><th>Table</th><th>Own-shop rows</th><th>Open</th></tr></thead><tbody>
@foreach($rows as $r)
<tr><td><strong>{{ $r['id'] }}</strong></td><td><div>{{ $r['name'] }}</div><small>{{ $r['acceptance'] }}</small></td><td>{{ $r['route_ready'] ? 'Registered' : 'Missing' }}</td><td>{{ $r['table_ready'] ? 'Found' : 'Missing' }}</td><td>{{ is_null($r['row_count']) ? 'Not counted' : $r['row_count'] }}</td><td>
@if($r['href'])
<a href="{{ $r['href'] }}">Open existing module</a>
@else
Missing route
@endif
</td></tr>
@endforeach
</tbody></table></div>
<p style="margin-top:18px"><strong>Acceptance status:</strong> A route or row count cannot prove full CRUD, tenant isolation, role checks or safe data deletion. Test each flow with genuine permitted shop records.</p>
</div></div>
@endsection
