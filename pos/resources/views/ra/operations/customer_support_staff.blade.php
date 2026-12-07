@extends('ra.layout')
@section('title','Website customer support')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Retail support</div><h1>Website customer tickets</h1><p class="sub">Tickets belonging to your shop and permitted branches only.</p></div></div>
<div class="card"><form method="GET"><label>Status <select name="status"><option value="">All</option>@foreach(['open','in_progress','waiting','resolved','closed'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select></label><button class="btn soft">Filter</button></form></div>
<div class="card"><div class="table-wrap"><table><thead><tr><th>Ticket</th><th>Branch ID</th><th>Priority</th><th>Status</th><th>Updated</th></tr></thead><tbody>
@forelse($tickets as $t)<tr><td><a href="{{ route('ra.customer-support.staff.show',$t->id) }}">#CS-{{ $t->id }} — {{ $t->subject }}</a></td><td>{{ $t->ra_branch_id }}</td><td>{{ ucfirst($t->priority) }}</td><td>{{ ucwords(str_replace('_',' ',$t->status)) }}</td><td>{{ $t->updated_at }}</td></tr>
@empty<tr><td colspan="5">No website customer tickets.</td></tr>@endforelse
</tbody></table></div>{{ $tickets->links() }}</div>
@endsection
