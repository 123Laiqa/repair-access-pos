@extends('ra.layout')
@section('title','Repair Notifications')
@section('topbar','Repair status notifications — staff inbox')
@section('content')
<div class="pagehead">
  <div><div class="eyebrow">R10 / STAFF TRACKING</div><h1>Repair Notifications</h1><p class="sub">Latest repair events for permitted branches. Mark updates as read. No messages sent to customers.</p></div>
  <div class="actions"><a class="btn light" href="{{ route('ra.repair_email.index') }}">Email settings</a> <a class="btn light" href="{{ route('ra.repairs') }}">All repairs</a></div>
</div>
@if(session('success'))<div class="card">{{ session('success') }}</div>@endif
<div class="card">
  <form method="GET" action="{{ route('ra.repair_notifications.index') }}" class="form-grid" style="align-items:end">
    <div class="field"><label>Branch</label><select name="branch"><option value="">All permitted branches</option>
    @foreach($permitted as $b)
      <option value="{{ $b->id }}" @selected((string)$branchId === (string)$b->id)>{{ $b->name }}</option>
    @endforeach
    </select></div>
    <div class="field"><label>Status filter</label><select name="changes"><option value="0">All repair events</option><option value="1" @selected($onlyChanges)>Status changes only</option></select></div>
    <div class="field"><label>Read status</label><select name="unread"><option value="0">All events</option><option value="1" @selected($unreadOnly)>Unread only</option></select></div>
    <div class="field"><button class="btn" type="submit">Filter</button></div>
  </form>
</div>
<div class="card">
  <h2>Repair updates · {{ number_format($unreadCount) }} unread</h2>
  <p class="sub">Updates are ordered by the recorded event date. Marking read is personal to the signed-in staff account and does not change repair status.</p>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Branch</th><th>Ticket</th><th>Change</th><th>Note</th><th>Read status</th></tr></thead>
    <tbody>
    @forelse($events as $event)
      <tr>
        <td>{{ $event->created_at }}</td><td>{{ $event->branch_name }}</td>
        <td><a href="{{ route('ra.repairs.show', $event->repair_slug ?: $event->repair_id) }}">RA-R{{ $event->repair_id }} — {{ $event->device_brand }} {{ $event->device_model }}</a></td>
        <td>{{ $event->old_status ?: '—' }} → {{ $event->new_status }}</td>
        <td>{{ \Illuminate\Support\Str::limit($event->note ?: '—',160) }}</td>
        <td>
          @if($event->read_at)
            <span>Read</span>
          @else
            <form action="{{ route('ra.repair_notifications.read',$event->id) }}" method="POST">@csrf
              <button class="btn light" type="submit">Mark read</button>
            </form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="6">No repair events match your filters.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $events->links() }}
</div>
@endsection
