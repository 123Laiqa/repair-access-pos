@extends('ra.layout')
@section('title','Wholesale Multi-Supplier Cart')
@section('content')
<div style="max-width:1100px;margin:auto">
 <div class="eyebrow">W44 / BUYER / WHOLESALE</div>
 <h1>Multi-Supplier Enquiry Cart</h1>
 <p style="color:#64748b">Build a cart from approved supplier listings. Sending the cart creates <strong>separate non-binding enquiries</strong> for each product, grouped by supplier. No checkout, order commitment, stock reservation, VAT invoice, payment or shipment.</p>
 @if(session('success'))<div class="card" style="background:#e8f8ef;color:#166534;margin:14px 0">{{ session('success') }}</div>@endif
 @if(session('error'))<div class="card" role="alert" style="background:#fff1f2;color:#991b1b;margin:14px 0">{{ session('error') }}</div>@endif
 @if($errors->any())<div class="card" role="alert" style="background:#fff1f2;color:#991b1b;margin:14px 0">{{ $errors->first() }}</div>@endif
 <section class="card" style="margin:16px 0">
  <h2 style="font-size:19px">Add an approved listing</h2>
  <form method="POST" action="{{ route('ra.wholesale.cart.add') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr));gap:12px;align-items:end">@csrf
    <label>Product <select name="product_id" required style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px">
     <option value="">Select an approved supplier listing</option>
     @foreach($products as $p)<option value="{{ $p->id }}">{{ $p->supplier_name }} — {{ $p->name }} ({{ $p->sku }}) · £{{ number_format((float)$p->unit_price,2) }} · MOQ {{ $p->min_order_quantity }} · Reported {{ $p->available_quantity }}</option>@endforeach
    </select></label>
    <label>Quantity <input name="quantity" type="number" min="1" max="100000" value="1" required style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px"></label>
    <button class="btn" type="submit">Save cart line</button>
  </form>
  <p style="font-size:13px;color:#64748b;margin-top:10px">Adding the same product again replaces its quantity. Supplier inventory is reported, not reserved.</p>
 </section>
 <section class="card" style="margin:16px 0">
  <h2 style="font-size:19px">Your draft cart ({{ $items->count() }} line(s))</h2>
  @forelse($items->groupBy('ra_shop_id') as $supplierId=>$lines)
   <h3 style="font-size:16px;margin:14px 0 6px">{{ $lines->first()->supplier_name ?? 'Supplier' }}</h3>
   @foreach($lines as $item)
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;border-bottom:1px solid #e2e8f0;padding:12px 0">
     <div><strong>{{ $item->name }}</strong> <span style="color:#64748b">({{ $item->sku }})</span><div style="font-size:13px;color:#64748b">Qty {{ $item->quantity }} · MOQ {{ $item->min_order_quantity }} · Reported {{ $item->available_quantity }} · £{{ number_format((float)$item->unit_price,2) }} each</div></div>
     <form method="POST" action="{{ route('ra.wholesale.cart.remove',$item->product_id) }}">@csrf <button type="submit" style="color:#b91c1c;background:#fff;border:1px solid #fecaca;border-radius:8px;padding:8px 12px">Remove</button></form>
    </div>
   @endforeach
  @empty
   <p style="color:#64748b">No draft cart lines yet.</p>
  @endforelse
  @if($items->isNotEmpty())
   <form method="POST" action="{{ route('ra.wholesale.cart.submit') }}" style="margin-top:18px">@csrf
    <input type="hidden" name="batch_key" value="{{ $token }}">
    <label>Buyer note (optional) <textarea name="buyer_note" rows="2" maxlength="600" style="width:100%;display:block;margin:8px 0 12px;padding:10px;border:1px solid #cbd5e1;border-radius:8px" placeholder="Brief enquiry context for suppliers"></textarea></label>
    <button class="btn" type="submit">Send {{ $items->count() }} separate enquiry request(s)</button>
    <p style="font-size:13px;color:#64748b;margin-top:10px">All lines revalidated at submission. A single failure rejects the entire batch, without partial enquiries.</p>
   </form>
  @endif
 </section>
 <section class="card"><h2 style="font-size:19px">Recent submitted batches</h2>
  @forelse($batches as $b)<p style="padding:7px 0;border-bottom:1px solid #e2e8f0">Batch #{{ $b->id }} · {{ $b->line_count }} enquiries · {{ $b->supplier_count }} supplier(s) · indicative £{{ number_format((float)$b->indicative_total,2) }} · {{ $b->created_at }}</p>
  @empty<p style="color:#64748b">No batches submitted yet.</p>@endforelse
  <a href="{{ route('ra.wholesale.orders.buyer') }}" style="display:inline-block;margin-top:10px">View separate enquiries and supplier decisions</a>
 </section>
</div>
@endsection
