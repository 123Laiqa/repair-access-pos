@extends('ra.layout')
@section('title','Support')
@section('topbar','Repair Access support')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ $isAdmin ? 'Platform support' : 'Shop support' }}</div><h1>Support tickets</h1><p class="sub">{{ $isAdmin ? 'Review and respond to requests from registered shops.' : 'Contact Repair Access platform support.' }}</p></div></div>
@if(!$isAdmin)
<div class="card"><h2>Raise a support request</h2><form method="POST" action="{{ route('ra.support.create') }}">@csrf<div class="form-grid">
<div class="field"><label>Subject *</label><input name="subject" required maxlength="200"></div>
<div class="field"><label>Priority</label><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="urgent">Urgent</option></select></div>
<div class="field full"><label>How can we help? *</label><textarea name="message" maxlength="8000" required></textarea></div></div><button class="btn">Send support request</button></form></div>
@endif
<div class="card"><div class="pagehead"><h2>Tickets</h2><form method="GET"><div class="actions"><select name="status"><option value="">All statuses</option>@foreach(['open','in_progress','waiting','resolved','closed'] as $s)<option @selected(request('status')===$s) value="{{ $s }}">{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach</select><button class="btn soft">Filter</button></div></form></div>
<div class="table-wrap"><table><thead><tr><th>Ticket</th><th>Shop</th><th>Priority</th><th>Status</th><th>Created</th></tr></thead><tbody>
@forelse($tickets as $t)<tr><td><a href="{{ route('ra.support.show',$t->id) }}"><b>#RA-S{{ $t->id }} — {{ $t->subject }}</b></a></td><td>{{ $t->shop_name }}</td><td>{{ ucfirst($t->priority) }}</td><td><span class="pill">{{ ucwords(str_replace('_',' ',$t->status)) }}</span></td><td>{{ $t->created_at }}</td></tr>
@empty <tr><td colspan="5" class="empty">No support tickets yet.</td></tr>@endforelse</tbody></table></div><div class="pagination">{{ $tickets->links() }}</div></div>
@endsection
