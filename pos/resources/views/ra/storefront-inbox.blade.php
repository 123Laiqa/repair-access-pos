@extends('ra.layout')
@section('title','Website requests')
@section('topbar','Website requests')
@section('content')
<div class="pagehead"><div><h1>Website requests</h1><p class="sub">Collection and delivery orders, repair bookings and trade-ins submitted by your website customers.</p></div></div>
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
@if($samples->isNotEmpty())
<div class="card"><h2>Test orders</h2><p class="sub">Orders for samples on your test website. They are not real: no stock was moved and there is no payment to take. They delete themselves after {{ config('ra_test_samples.keep_days') }} days.</p>
<div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Request</th><th>Status</th></tr></thead><tbody>
@foreach($samples as $s)
@php($d=json_decode($s->details,true))
<tr><td><strong>{{ $s->reference }}</strong><div>{{ $s->created_at }}</div></td>
<td>{{ $s->customer_name }}<div>{{ $s->customer_email }}</div><div>{{ $s->customer_phone }}</div></td>
<td><b>{{ $s->kind==='sell'?'Trade-in':'Pay at store' }}</b>@foreach($d['items'] as $line)<div>{{ $line['qty'] }} × {{ $line['name'] }}</div>@endforeach
@if($d['visit'])<div>Preferred visit · {{ $d['visit'] }}</div>@endif<b>£{{ number_format($s->total_pence/100,2) }}</b><div>{{ $d['notes'] }}</div></td>
<td><strong>TEST</strong><div>Nothing to do</div></td></tr>
@endforeach
</tbody></table></div></div>
@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Request</th><th>Status and actions</th></tr></thead><tbody>
@forelse($rows as $r)
@php($d=json_decode($r->details,true))
@php($delivery=($d['method']??'store')==='delivery')
<tr><td><strong>{{ $r->reference }}</strong><div>{{ $r->created_at }}</div></td>
<td>{{ $r->customer_name }}<div>{{ $r->customer_email }}</div><div>{{ $r->customer_phone }}</div></td>
<td><b>{{ $delivery?'UK delivery':['buy'=>'Pay at store','repair'=>'Repair booking','sell'=>'Trade-in','exchange'=>'Exchange'][$r->kind] }}</b>
@foreach($d['items'] as $line)<div>{{ $line['qty'] }} × {{ $line['name'] }}</div>@endforeach
<div>{{ $d['brand']??'' }} {{ $d['model']??'' }} {{ $d['service']??'' }}</div>
@if($delivery)<p>Ship to {{ implode(', ',array_filter($d['address'])) }}<br>Royal Mail delivery aim · {{ $d['delivery_estimate'] }}</p>@if(isset($d['tracking_reference']))<p>Tracking · {{ $d['tracking_reference'] }}</p>@endif @endif
@foreach($d['repair_addons']??[] as $addon)<div>{{ $addon['name'] }} · £{{ number_format($addon['price_pence']/100,2) }}</div>@endforeach
@if(isset($d['visit']))<div>Preferred visit · {{ $d['visit'] }}</div>@endif
@if(isset($d['payout']))<div>{{ $d['storage'] }} {{ $d['condition'] }} {{ $d['colour'] }} · {{ $d['payout'] }} payout requested</div>@endif
@if($r->kind==='exchange')
<div>Trade-in · {{ $d['trade']['name'] }} {{ $d['trade']['storage'] }} {{ $d['trade']['condition'] }}</div>
<div>£{{ number_format($d['purchase_pence']/100,2) }} + £{{ number_format($d['accessories_pence']/100,2) }} − £{{ number_format($d['trade_pence']/100,2) }}</div>
@if(isset($d['quoted_pence']))<div>Old device was £{{ number_format($d['quoted_pence']/100,2) }} online, £{{ number_format($d['trade_pence']/100,2) }} agreed after the check</div>@endif
@php($how=(['bank'=>'bank transfer','credit'=>'store credit','cash'=>'cash at store']+array_map('strtolower',\App\Services\RaPaymentMethods::METHODS))[$d['choice']]??'')
<b>{{ ['pay'=>'Customer owes','receive'=>'Shop owes customer','even'=>'Even swap, nothing owed'][$d['direction']] }}@if($d['net_pence']!==0) £{{ number_format(abs($d['net_pence'])/100,2) }} · {{ $how }}@endif</b>
@if($r->status==='pending_inspection')<div>Check the device, ID and condition before any money moves. If it is worth less or more, enter the price you agree with the customer.</div>@endif
@if($r->status==='payment_verified')<div>Online payment verified. Do not take payment again.</div>@endif
@if($r->status==='settled')<a href="{{ route('ra.sales.show',$d['collection_sale_id']) }}">Exchange receipt</a>@endif
@else
<b>£{{ number_format($r->total_pence/100,2) }}</b>
@endif
@if(($d['online_payment']['status']??null)==='paid')<div><strong>Paid online (Stripe)</strong></div>@elseif(($d['online_payment']['status']??null)==='pending')<div>Online payment started, not confirmed</div>@endif<div>{{ $d['notes'] }}</div></td>
<td>@if($r->kind==='repair')<a href="{{ route('ra.online_requests.index') }}">Review in repair inbox</a>@else{{ str_replace('_',' ',$r->status) }}@endif
@if($unreadIds->has($r->id))
<form method="POST" action="{{ route('ra.storefront.read', $r->id) }}">@csrf<button class="btn light" type="submit">Mark order as read</button></form>
@endif
<div>Email · {{ $r->email_state==='accepted'?'accepted by mail server':($r->email_state==='disabled'?'off at this shop':$r->email_state) }}</div>
@php($canCollect=in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
@if($r->kind==='buy' && $r->status==='pending' && $canCollect)
<details><summary>{{ $delivery?'Record payment and dispatch':'Complete collection' }}</summary>
<form method="POST" action="{{ route('ra.storefront.update',$r->id) }}">@csrf
<input type="hidden" name="decision" value="complete_collection">
@php($paidOnline=($d['online_payment']['status']??null)==='paid')
<p>@if($paidOnline)Paid online by the customer: take no payment. @else Collect £{{ number_format($r->total_pence/100,2) }} for the listed items. @endif The receipt uses the prices accepted on the website.</p>
@foreach($d['items'] as $line)
@if($serialized->has($line['product_id']))
<label>IMEI or serial for {{ $line['name'] }} <input required maxlength="120" name="serials[{{ $line['product_id'] }}]"></label>
@endif
@endforeach
@if($paidOnline)<input type="hidden" name="payment_method" value="card_recorded">@else<label>Payment received by <select name="payment_method" required><option value="">Select method</option>@unless($delivery)<option value="cash">Cash</option>@endunless<option value="card_recorded">Card already paid</option><option value="bank_transfer_recorded">Bank transfer already received</option></select></label>@endif
@if($delivery)<label>Tracking reference <input required maxlength="150" name="tracking"></label>@elseif(!$paidOnline)<label>Cash tendered (£) <input name="tendered" type="text" inputmode="decimal" placeholder="For cash payments"></label>@endif
<label><input type="checkbox" name="payment_received" value="1" required> I have received payment and am {{ $delivery?'dispatching this order':'handing these items to the customer' }}.</label>
<button class="btn" type="submit">Record payment and complete sale</button>
</form></details>
@elseif($r->kind==='buy' && in_array($r->status,['collected','dispatched'],true) && isset($d['collection_sale_id']) && $canCollect)
<a href="{{ route('ra.sales.show',$d['collection_sale_id']) }}">View receipt</a>
@elseif($r->kind==='buy' && $r->status==='at_counter')
<small>Previously handed to the counter. Check the existing sale records before any further action.</small>
@endif
@if(auth()->user()->ra_role!=='cashier')
<form method="POST" action="{{ route('ra.storefront.update',$r->id) }}">@csrf
@if($r->kind==='exchange' && in_array(auth()->user()->ra_role,['owner','manager'],true))
@if($r->status==='pending_inspection')
<label>Incoming IMEI or serial<input name="serial" maxlength="120"></label>
<label><input type="checkbox" name="id_checked" value="1"> I checked the seller’s ID and ownership</label>
<label>Agreed price for the old device (£), if it changed<input name="agreed_price" inputmode="decimal" maxlength="9" placeholder="{{ number_format($d['trade_pence']/100,2,'.','') }}"></label>
<label><input type="checkbox" name="price_agreed" value="1"> The customer agreed the new price</label>
@if($d['direction']!=='receive')
<label>If the shop now owes the customer, pay by<select name="receive_by"><option value="">Select method</option><option value="cash">Cash at store</option><option value="bank">Bank transfer</option>@if(\App\Services\Customers\RaStoreCredit::enabled((int)$r->ra_shop_id))<option value="credit">Store credit</option>@endif</select></label>
@endif
<button class="btn" name="decision" value="confirm_inspection">Device checked, confirm price</button>
@elseif($r->status==='checkout_open')
<button class="btn" name="decision" value="verify_exchange">Check Stripe payment</button>
@elseif($r->status==='checkout_starting')
<p>Checkout awaiting confirmation. Retry with the original reference on the customer website.</p>
@elseif($r->status==='payment_due' && $d['choice']!=='pay_at_store')
<p>The customer can pay the balance using Check status on the website.</p>
@elseif(in_array($r->status,['payment_due','payout_due','even_ready','payment_verified'],true))
@foreach($d['items'] as $item)
@if($item['serialized']??false)
<label>{{ $item['name'] }} · outgoing serial<input name="serials[{{ $item['product_id'] }}]" maxlength="120"></label>
@endif
@endforeach
@if($r->status==='payment_due')
<label>Balance received by<select name="counter_method"><option value="">Select method</option><option value="cash">Cash</option><option value="card_recorded">Card</option><option value="bank_transfer_recorded">Bank transfer</option></select></label>
@elseif($r->status==='payout_due' && $d['choice']==='bank')
@if($bankIds->has($r->id))
<button class="btn light" name="decision" value="show_bank_details" formtarget="_blank">Show bank details to pay</button>
<small>For the person paying. They are deleted when you post this exchange.</small>
@else
<small>No bank details are saved. Ask the customer for them when you pay.</small>
@endif
<label>Completed bank transfer reference<input name="payout_reference" maxlength="100"></label>
@endif
<label><input type="checkbox" name="confirmed" value="1">
@if($r->status==='payout_due')
{{ $d['choice']==='credit' ? 'I authorise issuing store credit.' : 'I confirm the customer already received the difference. This records the payout only.' }}
@elseif($r->status==='payment_due')
I confirm the balance was received at the counter.
@else
I confirm the devices are ready for handover.
@endif
</label>
<button class="btn" name="decision" value="settle_exchange">Post exchange and issue receipt</button>
@endif
@endif
@if(($r->kind!=='repair' && $r->status==='pending') || ($r->kind==='exchange' && in_array(auth()->user()->ra_role,['owner','manager'],true) && in_array($r->status,['pending_inspection','payment_due','payout_due','even_ready','checkout_expired'],true)))
@if($r->kind==='sell')<button class="btn" name="decision" value="at_counter">Hand to counter</button>@endif
<button class="btn" name="decision" value="cancelled">Cancel request</button>
@endif
@if($r->email_state==='failed')<button class="btn" name="decision" value="retry_email">Retry customer email</button>@endif
</form>
@endif</td></tr>
@empty<tr><td colspan="4">{{ $onlyUnread ? 'You have no unread pending website orders.' : 'Your website requests will appear here.' }}</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</div>
@endsection
