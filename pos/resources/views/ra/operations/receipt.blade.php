@extends('ra.layout')
@section('title','Sale receipt')
@section('topbar','Completed sale')
@section('content')
@include('ra.operations.partials.retail_document_print')
<div class="pagehead print-hide"><div><div class="eyebrow">Recorded transaction</div><h1>Receipt #{{ $document['document_number'] }}</h1></div><div class="actions"><a href="{{ route('ra.checkout') }}" class="btn soft">Back to POS</a><a href="{{ route('ra.invoices.show',$document['sale_id']) }}" class="btn soft">Payments &amp; credits</a>@if(($document['payment']['version'] ?? null)===2)<a href="{{ route('ra.payment-accounts.show',$document['sale_id']) }}" class="btn soft">Current balance / record payment</a>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'royal-mail'))<a class="btn soft" href="{{ route('ra.royal-mail.sale', $document['sale_id']) }}">Royal Mail postage</a>@endif
<button type="button" class="btn" onclick="raPrintReceipt('a4')">Print A4</button><button type="button" class="btn soft" onclick="raPrintReceipt('80')">Print 80mm</button>@if(\App\Services\Printing\RaPrintAgent::hasAgent((int) $sale->ra_shop_id, (int) $sale->ra_branch_id))<form method="POST" action="{{ route('ra.print-agent.sale', $sale->id) }}" style="display:inline">@csrf @php $raPrinters = \App\Services\Printing\RaPrintAgent::printers((int) $sale->ra_shop_id, (int) $sale->ra_branch_id); @endphp @if($raPrinters->count() > 1)<select name="printer" aria-label="Printer" style="width:auto;display:inline-block" onchange="localStorage.setItem('ra-printer',this.value)">@foreach($raPrinters as $raP)<option value="{{ $raP->id }}">{{ $raP->name }}</option>@endforeach</select><script>(function(s){var v=localStorage.getItem('ra-printer');if([].some.call(s.options,function(o){return o.value===v}))s.value=v})(document.currentScript.previousElementSibling)</script> @endif<button type="submit" class="btn soft">Send to shop printer</button></form>@endif</div></div>
@include('ra.operations.partials.document_printer', ['receiptPage' => true])
@if(\App\Services\Phones\PhoneTrade::for(auth()->user()) && \App\Services\Phones\Accounts::on((int) $sale->ra_shop_id))@include('ra.accounts._after', ['sale' => (int) $sale->id])@endif
@if(isset($retailExchanges) && $retailExchanges->isNotEmpty())
<div class="notice print-hide">Linked exchange:
@foreach($retailExchanges as $exchangeLink)
<a href="{{ route('ra.exchanges.show',$exchangeLink->id) }}">Return #{{ $exchangeLink->ra_sale_return_id }} · View refund and replacement receipts</a>@unless($loop->last)<br>@endunless
@endforeach
</div>
@endif
<div class="card ra-sale-receipt" style="max-width:760px;margin:auto">
@php $raPaper = \App\Services\Phones\Accounts::on((int) $sale->ra_shop_id) ? \App\Services\Phones\PhoneRules::shop((int) $sale->ra_shop_id) : null; $raLogo = $raPaper ? \App\Services\Phones\Papers::dataUri((int) $sale->ra_shop_id) : null; @endphp
@if($raLogo)<img src="{{ $raLogo }}" alt="{{ $document['seller']['name'] }}" style="display:block;max-width:min(260px,100%);max-height:90px;margin:0 0 12px">@endif
<h1>{{ $document['seller']['name'] }}</h1>
<h2>{{ $document['has_margin'] && $document['source']==='issued_snapshot' ? 'Margin scheme sales invoice' : 'Sale receipt' }} #{{ $document['document_number'] }}</h2>
<p>Date: {{ $document['issued_at'] }}</p>
@if($document['source']!=='issued_snapshot')
<p class="tiny">Historical receipt copy. Original supplier and customer identity details were not preserved with this sale. Contact details below come from current records; transaction amounts come from the recorded sale.</p>
@endif
<div class="ra-document-identity">
<div><strong>Supplier</strong><p>{{ $document['seller']['name'] }}
{{ $document['seller']['branch_name'] }}
{{ $document['seller']['address'] }}@if($document['seller']['phone'])<br>{{ $document['seller']['phone'] }}@endif</p>
@if($document['seller']['vat_number'])<p>VAT registration: {{ $document['seller']['vat_number'] }}</p>@endif</div>
@if(!$raPaper || $raPaper['receipt_customer'] === 'yes')<div><strong>Customer</strong><p>{{ $document['buyer']['name'] ?: 'Walk-in' }}@if($document['buyer']['address'])<br>{{ $document['buyer']['address'] }}@endif</p></div>@endif
</div>
<div class="table-wrap"><table><thead><tr><th>Description</th><th>Qty</th><th>Unit</th><th>Line total</th></tr></thead><tbody>
@foreach($document['lines'] as $line)
<tr><td>{{ $line['description'] }}<div class="tiny">@unless(str_starts_with($line['sku'], 'RA-TILL-'))SKU {{ $line['sku'] }}@endunless
@if($line['margin']) · Margin scheme - second hand goods @else {{ str_starts_with($line['sku'], 'RA-TILL-') ? '' : '· ' }}VAT rate {{ $line['vat_bps']/100 }}% @endif
@if($line['serial']) · IMEI / device serial {{ $line['serial'] }} @endif
@if($line['margin'] && $line['stockbook_number']) · Stockbook #{{ $line['stockbook_number'] }} @endif
</div></td><td data-label="Qty">{{ $line['quantity'] }}</td><td data-label="Unit">£{{ number_format($line['unit_pence']/100,2) }}</td><td data-label="Line total">£{{ number_format($line['gross_pence']/100,2) }}</td></tr>
@endforeach
</tbody></table></div>
<div class="ra-document-totals">
@if(!$document['has_margin'] || $document['totals']['customer_vat_pence']>0)
<p>{{ $document['has_margin'] ? 'Total before separately shown VAT' : 'Net' }}: <b>£{{ number_format($document['totals']['customer_net_pence']/100,2) }}</b></p>
<p>{{ $document['has_margin'] ? 'VAT on non-margin items' : 'VAT' }}: <b>£{{ number_format($document['totals']['customer_vat_pence']/100,2) }}</b></p>
@endif
<p>Total: <b>£{{ number_format($document['totals']['gross_pence']/100,2) }}</b></p>
@foreach(\App\Services\RaMultibuy::forSale((int) $sale->id) as $raOffer)<p>Offer {{ $raOffer->name }}: <b>£{{ number_format($raOffer->discount_pence/100,2) }} off</b></p>@endforeach
@php $raDiscount = \App\Services\RaTillDiscounts::forSale((int) $sale->id); @endphp
@if($raDiscount && $raDiscount->discount_pence > 0)<p>Includes {{ $raDiscount->kind === 'promo' ? 'promo code '.$raDiscount->code : 'a '.$raDiscount->percent.'% discount' }}: <b>£{{ number_format($raDiscount->discount_pence/100,2) }} off</b></p>@endif
@php $raMore = \App\Services\Phones\PhoneSale::forSale((int) $sale->id); @endphp
@if($raMore && $raMore->discount_pence > 0)<p>Includes a discount: <b>£{{ number_format($raMore->discount_pence/100,2) }} off{{ $raMore->discount_bps ? ' ('.rtrim(rtrim(number_format($raMore->discount_bps/100,2),'0'),'.').'%)' : '' }}</b></p>@endif
@if($raFx = \App\Services\Phones\Currency::words($raMore))<p>Agreed as <b>{{ $raFx }}</b></p>@endif
@if($raMore && $raMore->reverse_vat_pence > 0)<p>Reverse charge: VAT Act 1994 section 55A applies. Customer to account to HMRC for VAT of <b>£{{ number_format($raMore->reverse_vat_pence/100,2) }}</b>@if($raMore->customer_vat_number)<br>Customer VAT number: {{ $raMore->customer_vat_number }}@endif<br><span class="tiny">For: {{ implode(', ', json_decode((string) $raMore->reverse_serials, true) ?: []) }}</span></p>@endif
@if(isset($document['payment']['exchange']))
@php $ex = $document['payment']['exchange']; @endphp
<p>Exchange · {{ $ex['reference'] }}</p>
<p>Trade-in value · £{{ number_format($ex['trade']/100,2) }}</p>
<p>Applied to this sale · £{{ number_format($ex['applied']/100,2) }}</p>
@if($ex['net'])
<p>Balance received · {{ str_replace('_',' ',$ex['method']) }} · £{{ number_format($ex['net']/100,2) }}</p>
@elseif($ex['payout'])
<p>Customer received · {{ $ex['payout_method'] }} · £{{ number_format($ex['payout']/100,2) }}</p>
@else
<p>Even exchange · no payment</p>
@endif
@elseif(($document['payment']['version'] ?? null)===2)
<p>Paid at issue: <b>£{{ number_format($document['payment']['paid_pence']/100,2) }}</b></p>
<p>Balance due at issue: <b>£{{ number_format($document['payment']['balance_due_pence']/100,2) }}</b></p>
@foreach($document['payment']['tenders'] as $tender)
<p>{{ ucwords(str_replace('_',' ',$tender['method'])) }}: <b>£{{ number_format($tender['amount_pence']/100,2) }}</b>
@if($tender['method']==='cash')<span class="tiny"> · Received £{{ number_format($tender['received_pence']/100,2) }} · Change £{{ number_format($tender['change_pence']/100,2) }}</span>@endif
@if($tender['reference'])<span class="tiny"> · {{ $tender['reference'] }}</span>@endif</p>
@endforeach
<p class="tiny">These are the payments and balance when this document was issued. Later payments, goods credits and refunds have separate records. Card and bank-transfer entries are staff-recorded payments.</p>
@else
@if(!empty($sale->price_list_name))<p>Prices · {{ $sale->price_list_name }}</p>@endif
@php $ownPay = \App\Services\Customers\RaPayMethods::forSale((int) $sale->id); @endphp
<p>Payment · {{ $ownPay ? reset($ownPay) : ucwords(str_replace('_',' ',$document['payment']['method'])) }}: <b>£{{ number_format($document['payment']['paid_pence']/100,2) }}</b></p>
@if($document['payment']['method']==='cash')
<p>Cash tendered: <b>£{{ number_format($document['payment']['tendered_pence']/100,2) }}</b></p>
<p>Change: <b>£{{ number_format($document['payment']['change_pence']/100,2) }}</b></p>
@endif
@endif
</div>
@if($raMore && $raMore->note)<p style="white-space:pre-line"><b>Note:</b> {{ $raMore->note }}</p>@endif
@if(\App\Services\Phones\Accounts::on((int) $sale->ra_shop_id))
@php $raUnder = \App\Services\Phones\Invoices::under((int) $sale->ra_shop_id, (int) $sale->id); @endphp
@if($raUnder['balance'])<p>Previous balance: <b>{{ \App\Services\Phones\PhoneTrade::money($raUnder['balance'][0]) }}</b><br>Balance after this sale: <b>{{ \App\Services\Phones\PhoneTrade::money($raUnder['balance'][1]) }}</b></p>@endif
@if($raMore && ($raUnder['bank'] || $raUnder['payment_note']))<p style="white-space:pre-line"><b>How to pay</b><br>{{ trim($raUnder['bank']."\n".$raUnder['payment_note']) }}</p>@endif
@if($raUnder['receipt_terms'])<p class="tiny" style="white-space:pre-line">{{ $raUnder['receipt_terms'] }}</p>@endif
@endif
@if($document['has_margin'])<p class="tiny">Margin scheme - second hand goods. VAT on margin items is not shown separately.</p>@endif
</div>
@if(config('ra_desktop_devices.printing') && str_starts_with((string) session('message'), 'Sale completed'))
{{-- Desktop till only: prints this receipt and opens the cash drawer as set on that computer. Browsers ignore it. --}}
<script>if (window.raTill) window.raTill.saleCompleted({receipt_path: '/pos/sales/{{ (int) $sale->id }}', cash: {{ ($document['payment']['method'] ?? null) === 'cash' ? 'true' : 'false' }}}).catch(function () {});</script>
@endif
@if(request()->query('print'))<script>addEventListener('load', function () { print(); });</script>@endif
@endsection
