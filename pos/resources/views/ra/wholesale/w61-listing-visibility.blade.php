@extends('ra.layout')
@section('title','Supplier Listing Visibility')
@section('content')
<div style="max-width:1100px;margin:auto">
 <div class="eyebrow">W61 / WHOLESALE SUPPLIER</div>
 <h1>Pause or Resume Listings</h1><p><a class="btn" href="{{ route('ra.wholesale.images.supplier') }}">Manage product image submissions</a></p>
 <p style="color:#64748b">Temporarily hide a previously approved wholesale listing from new buyer enquiries. Paused listings keep their original Superadmin approval and can be resumed by this supplier. Existing enquiries and their statuses are <strong>not</strong> cancelled, and no physical stock changes.</p>
 @if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
 @if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
 @if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{$e}}</li>@endforeach</ul></div>@endif
 <section class="card" style="margin:18px 0">
  <h2>Approved and paused listings</h2>
  @forelse($items as $item)
   <div style="border-top:1px solid #e2e8f0;padding:16px 0;display:grid;grid-template-columns: minmax(200px,1fr) minmax(220px,1fr);gap:18px;align-items:start">
    <div><strong>{{ $item->name }}</strong><div style="color:#64748b">{{ $item->sku }} · Reported quantity {{ $item->available_quantity }} · £{{ number_format((float)$item->unit_price,2) }}</div>
     <div style="font-weight:700;color:{{ $item->status==='approved'?'#166534':'#92400e' }}">{{ $item->status==='approved'?'Visible to buyers':'PAUSED — hidden from new enquiries' }}</div>
    </div>
    <form method="POST" action="{{route('ra.wholesale.visibility.change',['id'=>$item->id])}}">@csrf
     <input type="hidden" name="action" value="{{ $item->status==='approved'?'pause':'resume' }}">
     <label>Reason (required)<input name="reason" maxlength="500" minlength="5" required placeholder="e.g. temporarily out of supply" style="width:100%"></label>
     <button type="submit" class="btn btn-primary" style="margin-top:8px" onclick="return confirm('Confirm {{ $item->status==='approved'?'PAUSE':'RESUME' }} for this listing?')">{{ $item->status==='approved'?'Pause listing':'Resume listing' }}</button>
    </form>
   </div>
  @empty <p>No approved or paused listings for this supplier.</p> @endforelse
  {{ $items->links() }}
 </section>
 <section class="card"><h2>Recent visibility changes</h2><div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;text-align:left"><thead><tr><th>When</th><th>SKU</th><th>Change</th><th>Reason</th><th>Actor ID</th></tr></thead><tbody>
 @forelse($history as $h)<tr><td>{{ $h->created_at }}</td><td>{{ $h->sku }}</td><td>{{ $h->old_status }} → {{ $h->new_status }}</td><td>{{ $h->reason }}</td><td>{{ $h->changed_by }}</td></tr>
 @empty <tr><td colspan="5">No visibility changes yet.</td></tr>@endforelse
 </tbody></table></div></section>
</div>
@endsection
