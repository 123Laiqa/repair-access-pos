@extends('ra.layout')
@section('title', 'Wholesale Product Details')
@section('content')
<div style="max-width:1080px;margin:0 auto">
  <div class="eyebrow">W67 / W07 / WHOLESALE PRODUCT DETAILS</div>
  <h1 style="overflow-wrap:anywhere">{{ $product->name }}</h1>
  <p style="color:#64748b">Only an active approved supplier listing is displayed. All prices and quantities below are supplier-reported; no stock reservation or paid checkout occurs.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:18px;align-items:start;margin:18px 0">
    <section class="card" style="padding:24px">
      <div style="display:flex;gap:15px;align-items:center;margin-bottom:16px">
        @php $w68imageId=\Illuminate\Support\Facades\Schema::hasTable('ra_wholesale_product_images') ? \Illuminate\Support\Facades\DB::table('ra_wholesale_product_images')->where('product_id',$product->id)->where('supplier_shop_id',$product->ra_shop_id)->where('status','approved')->orderByDesc('id')->value('id') : null; @endphp
@if($w68imageId)<a href="{{ route('ra.wholesale.images.file', $w68imageId) }}" target="_blank" rel="noopener noreferrer" aria-label="Open approved product image" title="View approved product image"><img src="{{ route('ra.wholesale.images.file', $w68imageId) }}" alt="Admin-approved supplier image for {{ $product->name }}" loading="lazy" style="width:150px;height:150px;max-width:40vw;flex-shrink:0;object-fit:contain;border:1px solid #dbeafe;border-radius:12px"></a>@else
<div aria-label="Product image unavailable" style="width:84px;height:84px;flex-shrink:0;border:1px solid #dbeafe;border-radius:12px;background:#f8fafc;display:grid;place-items:center;color:#64748b;font-size:12px;text-align:center;padding:8px">No verified image</div>@endif
        <div><span style="color:#64748b">{{ ucfirst($product->category) }} · SKU {{ $product->sku }}</span><h2 style="margin:6px 0">£{{ number_format((float)$product->unit_price, 2) }} <small style="font-size:13px;font-weight:400">per unit</small></h2></div>
      </div>
      <dl style="display:grid;grid-template-columns:max-content 1fr;gap:10px 16px;line-height:1.5;overflow-wrap:anywhere">
        <dt><strong>Supplier</strong></dt><dd style="margin:0">{{ $product->supplier_name }}</dd>
        <dt><strong>Minimum order</strong></dt><dd style="margin:0">{{ $product->min_order_quantity }} unit(s)</dd>
        <dt><strong>Reported quantity</strong></dt><dd style="margin:0">{{ $product->available_quantity }} unit(s), not reserved</dd>
        <dt><strong>Lead time</strong></dt><dd style="margin:0">{{ $product->lead_time_days }} day(s), supplier estimate</dd>
      </dl>
      @if($product->description)<h3 style="margin-top:22px">Supplier description</h3><p style="overflow-wrap:anywhere;white-space:pre-line">{{ $product->description }}</p>@endif
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px"><a class="btn" href="{{ route('ra.wholesale.orders.buyer') }}">Open non-binding enquiry</a><a href="{{ route('ra.wholesale.catalogue.browse') }}">Browse catalogue</a></div>
    </section>
    <section class="card" style="padding:24px">
      <h2 style="margin-top:0;font-size:20px">Compatibility, condition &amp; warranty</h2>
      @if($details)
        <p><strong>Supplier-provided compatible devices</strong></p><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $details->compatible_devices }}</p>
        <p><strong>Condition / grade:</strong> {{ strtoupper(str_replace('_', ' ', $details->condition_grade)) }}</p>
        <p><strong>Supplier warranty period:</strong> {{ $details->warranty_days }} day(s)</p>
        <p><strong>Supplier warranty terms</strong></p><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $details->warranty_terms }}</p>
        @if($details->technical_notes)<p><strong>Technical notes</strong></p><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $details->technical_notes }}</p>@endif
        <p style="color:#64748b;font-size:13px">These supplier-submitted fields were manually approved for display; approval does not certify fit, quality or a platform warranty.</p>
      @else
        <p style="color:#64748b">Compatibility, grade and supplier warranty terms have not been approved for display. Ask the supplier before buying.</p>
      @endif
      <hr style="border:0;border-top:1px solid #e2e8f0;margin:18px 0">
      <h3>VAT &amp; product image</h3>
{{-- W69 approved image display: moderation is not authenticity/quality certification. --}}
@if($w68imageId)
<p style="color:#64748b">This supplier image was approved for display by a Superadmin. Approval does not independently certify the product, condition, ownership or image accuracy.</p>
@else
<p style="color:#64748b">No approved supplier image is currently available for this listing.</p>
@endif
<p style="color:#64748b">VAT rate and VAT-inclusive price are not yet verified. No VAT amount is calculated or implied.</p>
    </section>
  </div>
</div>
@endsection
