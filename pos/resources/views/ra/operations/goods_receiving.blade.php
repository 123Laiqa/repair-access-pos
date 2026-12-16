@extends('ra.layout')
@section('title','Goods received')
@section('topbar','Goods received')
@section('content')
<style>
.retail-receiving{min-width:0}.retail-receiving .card,.retail-receiving .table-wrap{min-width:0;max-width:100%}.retail-receiving .table-wrap:focus-visible{outline:3px solid #85b9fb;outline-offset:3px}.retail-receiving td{overflow-wrap:anywhere}.retail-receiving form{min-width:185px}.retail-receiving form label{margin-bottom:10px}.retail-receiving input[type=number]{max-width:100px;display:block}.retail-receiving .btn{white-space:normal}.retail-receiving h1,.retail-receiving p{overflow-wrap:anywhere}
</style>
<div class="retail-receiving">
<div class="pagehead"><div><div class="eyebrow">Stock purchasing</div><h1>Goods received</h1><p class="sub">{{ $o->reference }} · {{ ucfirst($o->status) }} · Branch #{{ $o->ra_branch_id }} · Expected delivery: {{ !empty($o->expected_delivery_on) ? \Illuminate\Support\Carbon::parse($o->expected_delivery_on)->format('j M Y') : 'not set' }}</p></div><a class="btn soft" href="{{ route('ra.po.show',$o->id) }}">Purchase order</a></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<section class="card" aria-labelledby="receive-goods-heading"><h2 id="receive-goods-heading">Receive delivered items</h2><p>Check the delivered items, then confirm the quantity received. This adds them to branch stock and leaves payments unchanged.</p>
@if($o->status==='draft')<p class="notice">Submit this purchase order before recording a delivery.</p>@endif
<div class="table-wrap" role="region" aria-label="Ordered items and delivery quantities" tabindex="0"><table><thead><tr><th>Product / SKU</th><th>Ordered</th><th>Received</th><th>Remaining</th><th>Receive now</th></tr></thead><tbody>
@foreach($lines as $line)
@php $done=(int)($received[$line->id]??0);$left=max(0,(int)$line->quantity-$done); @endphp
<tr><td>{{ $line->product_name }}<div class="table-sub">{{ $line->sku }}</div></td><td>{{ $line->quantity }}</td><td>{{ $done }}</td><td>{{ $left }}</td><td>
@if($o->status==='submitted' && $left>0)
<form method="post" action="{{ route('ra.grn.receive',$o->id) }}">@csrf<input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Quantity to receive<input type="number" name="quantity" min="1" max="{{ $line->serialized ? 1 : min(10000,$left) }}" value="1" required></label>
@if($line->serialized)<label>IMEI / serial<input data-camera-scan name="serial" maxlength="120" required placeholder="Unique IMEI or serial"></label><p class="tiny">Record each tracked device separately.</p>@endif
<button class="btn small" type="submit" onclick="return confirm('Confirm physical receipt and add stock?')">Confirm receipt</button></form>
@else<span class="muted">{{ $left === 0 ? 'Fully received' : 'No receipt action' }}</span>@endif</td></tr>
@endforeach
</tbody></table></div></section>
@php
 $bulkLines=$lines->filter(fn($l)=>$l->serialized && ((int)$l->quantity-(int)($received[$l->id]??0))>0)->values();
 $bulkCheck=session('bulk_check');
@endphp
@if($o->status==='submitted' && $bulkLines->isNotEmpty())
<section class="card" id="bulk-receive" aria-labelledby="bulk-receive-heading"><h2 id="bulk-receive-heading">Receive several devices</h2>
<p>Scan or paste one device per line: <strong>IMEI, unit cost, box, row</strong>. Only the IMEI is needed; a blank cost uses the order price. Every row is checked first. If any row has a problem, nothing is received.</p>
<form method="post" action="{{ route('ra.grn.bulk_receive',$o->id) }}" id="bulk-form">@csrf<input type="hidden" name="batch_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="field"><label for="bulk-line">Order line</label><select id="bulk-line" name="line_id" required>@foreach($bulkLines as $l)<option value="{{ $l->id }}" data-cost="{{ $l->unit_cost_pence }}" @selected((int)old('line_id',$bulkCheck['line_id'] ?? 0)===(int)$l->id)>{{ $l->product_name }} ({{ $l->sku }}) — {{ (int)$l->quantity-(int)($received[$l->id]??0) }} still due · £{{ number_format($l->unit_cost_pence/100,2) }} each</option>@endforeach</select></div>
<div class="field"><label for="bulk-rows">Devices (up to 200 lines)</label><textarea id="bulk-rows" name="rows" rows="8" maxlength="30000" required spellcheck="false" autocomplete="off" placeholder="359000000000301, 150.00, A1, 2">{{ old('rows') }}</textarea></div>
<div class="quick"><button class="btn soft small" type="button" id="bulk-check">Check rows</button><button class="btn small" type="submit" id="bulk-submit" onclick="return confirm('Confirm physical receipt of every device listed and add them to stock?')">Receive all devices</button></div>
<p class="tiny" id="bulk-status" role="status" aria-live="polite">@if($bulkCheck){{ $bulkCheck['ready'] }} ready, {{ $bulkCheck['problems'] }} need attention.@endif</p>
<div class="table-wrap" id="bulk-results-wrap" @unless($bulkCheck) hidden @endunless><table style="min-width:0;table-layout:fixed"><thead><tr><th style="width:8%">Line</th><th style="width:30%">IMEI / serial</th><th style="width:14%">Unit cost</th><th style="width:16%">Location</th><th>Result</th></tr></thead><tbody id="bulk-results">
@foreach(($bulkCheck['rows'] ?? []) as $row)<tr data-ok="{{ $row['ok'] ? 1 : 0 }}"><td>{{ $row['line'] }}</td><td>{{ $row['serial'] ?: '—' }}</td><td>{{ $row['unit_cost_pence'] === null ? '—' : '£'.number_format($row['unit_cost_pence']/100,2) }}</td><td>{{ trim(($row['box_number'] ? 'Box '.$row['box_number'] : '').' '.($row['row_number'] ? 'Row '.$row['row_number'] : '')) ?: '—' }}</td><td style="color:{{ $row['ok'] ? '#067647' : '#b42318' }}">{{ $row['ok'] ? 'Ready' : implode(' ', $row['errors']) }}</td></tr>@endforeach
</tbody></table></div></form></section>
<script>
(()=>{const form=document.getElementById('bulk-form');if(!form)return;
 const status=document.getElementById('bulk-status'),body=document.getElementById('bulk-results'),wrap=document.getElementById('bulk-results-wrap');
 const money=p=>'£'+(p/100).toFixed(2);
 document.getElementById('bulk-check').addEventListener('click',async()=>{
  const rows=document.getElementById('bulk-rows').value;
  if(!rows.trim()){status.textContent='Paste or scan at least one IMEI.';return;}
  status.textContent='Checking…';body.replaceChildren();
  try{const r=await fetch(@json(route('ra.grn.bulk_check',$o->id)),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':form.querySelector('input[name=_token]').value},
    body:JSON.stringify({line_id:Number(document.getElementById('bulk-line').value),rows})});
   const j=await r.json().catch(()=>({}));
   if(!r.ok){status.textContent=j.message||'The rows could not be checked.';return;}
   j.rows.forEach(row=>{const tr=document.createElement('tr');tr.dataset.ok=row.ok?'1':'0';
    [String(row.line),row.serial||'—',(row.unit_cost_pence===null?'—':money(row.unit_cost_pence)),[row.box_number?'Box '+row.box_number:'',row.row_number?'Row '+row.row_number:''].join(' ').trim()||'—',row.ok?'Ready':row.errors.join(' ')]
     .forEach((t,i)=>{const td=document.createElement('td');td.textContent=t;if(i===4)td.style.color=row.ok?'#067647':'#b42318';tr.appendChild(td);});
    body.appendChild(tr);});
   wrap.hidden=false;
   status.textContent=j.ready+' ready, '+j.problems+' need attention.'+(j.problems?' Fix them before receiving.':' Ready to receive.');
  }catch(e){status.textContent='The rows could not be checked. Try again.';}
 });
})();
</script>
@endif
<section class="card" id="receipt-history" aria-labelledby="receipt-history-heading"><h2 id="receipt-history-heading">Delivery history</h2><p class="tiny">{{ $receipts->total() }} receipts · Page {{ $receipts->currentPage() }} of {{ $receipts->lastPage() }}</p>
<div class="table-wrap" role="region" aria-label="Recorded delivery history" tabindex="0"><table><thead><tr><th>Receipt</th><th>Order line</th><th>Quantity</th><th>IMEI / serial</th><th>Unit cost</th><th>Received at</th></tr></thead><tbody>
@forelse($receipts as $receipt)<tr><td>#{{ $receipt->id }}</td><td>{{ $receipt->ra_purchase_order_line_id }}</td><td>{{ $receipt->quantity }}</td><td>{{ $receipt->serial ?: '—' }}</td><td>{{ isset($receipt->unit_cost_pence) && $receipt->unit_cost_pence !== null ? '£'.number_format($receipt->unit_cost_pence/100,2) : '—' }}</td><td>{{ $receipt->created_at }}</td></tr>
@empty<tr><td colspan="6">{{ $receipts->total() ? 'No deliveries on this page.' : 'No deliveries recorded for this order.' }}</td></tr>@endforelse
</tbody></table></div><nav class="quick" aria-label="Delivery history pages">@if($receipts->currentPage()>1)<a class="btn soft" href="{{ route('ra.grn.show',$o->id) }}#receipt-history">First page</a>@endif @if($receipts->previousPageUrl())<a class="btn soft" href="{{ $receipts->previousPageUrl() }}#receipt-history">Previous page</a>@endif @if($receipts->nextPageUrl())<a class="btn soft" href="{{ $receipts->nextPageUrl() }}#receipt-history">Next page</a>@endif</nav></section>
</div>
@endsection
