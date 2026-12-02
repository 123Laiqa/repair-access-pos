@extends('ra.layout')
@section('title','Complaint notifications')
@section('topbar','Complaint notifications')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CUSTOMER SERVICE</div><h1>Complaint notifications</h1><p class="sub">Case activity for your permitted shop and branches. In-app activity only; no email, SMS or push delivery.</p></div><a class="btn soft" href="{{ route('ra.w111.complaints.index') }}">Customer complaints</a></div>
@if(session('message'))<div class="card">{{ session('message') }}</div>@endif
@if(!$ready)
<div class="card"><h2>W116 migration pending</h2><p>In-app read acknowledgements will be available after the additive MySQL migration.</p></div>
@else
<div class="card"><div class="pagehead"><h2>Recent activity (latest 100)</h2><div class="actions"><a class="btn soft" href="{{ route('ra.w116.notifications.index') }}">All</a><a class="btn soft" href="{{ route('ra.w116.notifications.index',['view'=>'unread']) }}">Unread</a></div></div>
<p class="sub">Only case reference, subject, event type and timestamp are displayed here. Open a permitted case to see its history.</p>
<div class="table-wrap"><table><thead><tr><th>Case</th><th>Event</th><th>Time</th><th>Read status</th><th>Action</th></tr></thead><tbody>
@forelse($items as $item)
<tr><td><a href="{{ route('ra.w111.complaints.show',$item->ra_customer_complaint_id) }}">{{ $item->reference }}</a><div class="sub">{{ $item->subject }}</div></td><td>{{ str_replace('_',' ',ucfirst($item->event_type)) }}</td><td>{{ $item->created_at }}</td><td>{{ $item->read_at ? 'Read' : 'Unread' }}</td><td>@if(!$item->read_at)<form method="POST" action="{{ route('ra.w116.notifications.read') }}">@csrf<input type="hidden" name="event_id" value="{{ $item->id }}"><button class="btn soft">Mark read</button></form>@else — @endif</td></tr>
@empty<tr><td colspan="5">No permitted case activity in this view.</td></tr>@endforelse
</tbody></table></div></div>
@endif
@endsection
