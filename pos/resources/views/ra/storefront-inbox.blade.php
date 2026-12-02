@extends('ra.layout')
@section('title','Website requests')
@section('topbar','Website requests')
@section('content')
<div class="pagehead"><div><h1>Website requests</h1><p class="sub">Collection orders, repair bookings and trade-ins submitted by your website customers.</p></div></div>
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
<p>@if(\Illuminate\Support\Facades\Route::has('ra.record-files.index'))<a class="btn light" href="{{ route('ra.record-files.index', ['domain'=>'trade-ins']) }}">Trade-in spreadsheets</a>@endif</p>
@endif
@if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Schema::hasTable(\App\Services\WebsiteReceiptPreferences::TABLE) && \App\Support\RaShopFeatures::allows((int)auth()->user()->ra_shop_id,'website-customer-receipts'))
<p><a class="btn light" href="{{ route('ra.website.customer-emails') }}">Customer email settings</a></p>
@endif
@if($alertsReady)
<p><a class="btn light" href="{{ route('ra.storefront.inbox', $onlyUnread ? [] : ['unread'=>1]) }}">{{ $onlyUnread ? 'Show all website requests' : 'Show my unread orders' }}</a></p>
@endif
@if(session('status'))<div class="notice">{{ session('status') }}</div>@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Request</th><th>Status and actions</th></tr></thead><tbody>
@forelse($rows as $r)
@php($d=json_decode($r->details,true))
<tr><td><strong>{{ $r->reference }}</strong><div>{{ $r->created_at }}</div></td>
<td>{{ $r->customer_name }}<div>{{ $r->customer_email }}</div><div>{{ $r->customer_phone }}</div></td>
<td><b>{{ ['buy'=>'Pay at store','repair'=>'Repair booking','sell'=>'Trade-in'][$r->kind] }}</b>
@foreach($d['items'] as $line)<div>{{ $line['qty'] }} × {{ $line['name'] }}</div>@endforeach
<div>{{ $d['brand']??'' }} {{ $d['model']??'' }} {{ $d['service']??'' }}</div>
@if(isset($d['visit']))<div>Preferred visit · {{ $d['visit'] }}</div>@endif
@if(isset($d['payout']))<div>{{ $d['storage'] }} {{ $d['condition'] }} {{ $d['colour'] }} · {{ $d['payout'] }} payout requested</div>@endif
<b>£{{ number_format($r->total_pence/100,2) }}</b><div>{{ $d['notes'] }}</div></td>
<td>@if($r->kind==='repair')<a href="{{ route('ra.online_requests.index') }}">Review in repair inbox</a>@else{{ str_replace('_',' ',$r->status) }}@endif
@if($unreadIds->has($r->id))
<form method="POST" action="{{ route('ra.storefront.read', $r->id) }}">@csrf<button class="btn light" type="submit">Mark order as read</button></form>
@endif
<div>Email · {{ $r->email_state==='accepted'?'accepted by mail server':($r->email_state==='disabled'?'off at this shop':$r->email_state) }}</div>
@php($canCollect=in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
@if($r->kind==='buy' && $r->status==='pending' && $canCollect)
<details><summary>Complete collection</summary>
<form method="POST" action="{{ route('ra.storefront.update',$r->id) }}">@csrf
<input type="hidden" name="decision" value="complete_collection">
<p>Collect £{{ number_format($r->total_pence/100,2) }} for the listed items. The receipt uses the prices accepted on the website.</p>
@foreach($d['items'] as $line)
@if($serialized->has($line['product_id']))
<label>IMEI or serial for {{ $line['name'] }} <input required maxlength="120" name="serials[{{ $line['product_id'] }}]"></label>
@endif
@endforeach
<label>Payment received by <select name="payment_method" required><option value="">Select method</option><option value="cash">Cash</option><option value="card_recorded">Card already paid</option><option value="bank_transfer_recorded">Bank transfer already received</option></select></label>
<label>Cash tendered (£) <input name="tendered" type="text" inputmode="decimal" placeholder="For cash payments"></label>
<label><input type="checkbox" name="payment_received" value="1" required> I have received payment and am handing these items to the customer.</label>
<button class="btn" type="submit">Record payment and complete sale</button>
</form></details>
@elseif($r->kind==='buy' && $r->status==='collected' && isset($d['collection_sale_id']) && $canCollect)
<a href="{{ route('ra.sales.show',$d['collection_sale_id']) }}">View receipt</a>
@elseif($r->kind==='buy' && $r->status==='at_counter')
<small>Previously handed to the counter. Check the existing sale records before any further action.</small>
@endif
@if(auth()->user()->ra_role!=='cashier')
<form method="POST" action="{{ route('ra.storefront.update',$r->id) }}">@csrf
@if($r->kind!=='repair' && $r->status==='pending')
@if($r->kind==='sell')<button class="btn" name="decision" value="at_counter">Hand to counter</button>@endif
<button class="btn" name="decision" value="cancelled">Cancel request</button>
@endif
@if($r->email_state==='failed')<button class="btn" name="decision" value="retry_email">Retry customer email</button>@endif
</form>
@endif</td></tr>
@empty<tr><td colspan="4">{{ $onlyUnread ? 'You have no unread pending website orders.' : 'Your website requests will appear here.' }}</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</div>
@endsection
