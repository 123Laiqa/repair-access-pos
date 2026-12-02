@extends('ra.layout')
@section('title','Wholesale Accessories Filters')
@section('content')
<div style="max-width:1180px;margin:0 auto">
  <div class="eyebrow">W66 / W06 / WHOLESALE ACCESSORIES</div>
  <h1>Find Wholesale Accessories</h1>
  <p style="color:#64748b">Only approved active Accessories listings from other approved suppliers. Type, brand, colour, pack and compatibility fields are <strong>text searches, not verified product attributes or guaranteed device fit</strong>. @if($hasDetails) Approved W30 compatibility text is searchable when available. @endif Prices and quantities are supplier-reported.</p>
  <section class="card" style="margin:16px 0;padding:22px">
    <h2 style="font-size:19px;margin:0 0 15px">Accessories filters</h2>
    <form method="GET" action="{{ route('ra.wholesale.accessories.filters') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:12px;align-items:end">
      @foreach(['q'=>['Keyword / SKU','Cable, case, SKU...'],'type'=>['Accessory type (text)','Case, cable, charger...'],'brand'=>['Brand (text)','Anker, Apple...'],'compatibility'=>['Compatibility (text)','iPhone 15, USB-C...'],'color'=>['Colour (text)','Black, blue...'],'pack'=>['Pack (text)','3 pack, 10 pcs...']] as $key=>$item)
        <label>{{ $item[0] }} <input type="search" name="{{ $key }}" maxlength="{{ $key==='q'||$key==='compatibility' ? 100 : ($key==='brand'||$key==='color'||$key==='pack' ? 60 : 80) }}" value="{{ $filters[$key] }}" placeholder="{{ $item[1] }}" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      @endforeach
      <label>Min price (£) <input type="number" name="min_price" min="0" max="999999.99" step="0.01" value="{{ $filters['min_price'] }}" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Max price (£) <input type="number" name="max_price" min="0" max="999999.99" step="0.01" value="{{ $filters['max_price'] }}" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Sort <select name="sort" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px">@foreach(['newest'=>'Newest','price_low'=>'Lowest price','price_high'=>'Highest price','stock_high'=>'Highest reported quantity','name'=>'Product name'] as $key=>$name)<option value="{{ $key }}" @selected($filters['sort']===$key)>{{ $name }}</option>@endforeach</select></label>
      <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="available" value="1" @checked($filters['available']==='1')> Supplier reports quantity above zero</label>
      <div style="display:flex;gap:9px;flex-wrap:wrap;align-items:center"><button class="btn" type="submit">Apply filters</button><a href="{{ route('ra.wholesale.accessories.filters') }}">Reset</a></div>
    </form>
    @if($errors->any())<p role="alert" style="color:#b91c1c">{{ $errors->first() }}</p>@endif
  </section>
  <p style="color:#64748b;margin:16px 0">{{ number_format($products->total()) }} approved accessories listing(s) · Showing {{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }}</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(285px,1fr));gap:14px">
    @forelse($products as $item)
      <article class="card" style="margin:0">
        <h2 style="font-size:18px;margin-top:0">{{ $item->name }}</h2>
        <p style="color:#64748b">SKU {{ $item->sku }}</p>
        <p><strong>£{{ number_format((float)$item->unit_price,2) }}</strong> / unit</p>
        <p>Supplier: {{ $item->supplier_name }}</p>
        <p>MOQ {{ $item->min_order_quantity }} · Reported quantity {{ $item->available_quantity }} · Lead time {{ $item->lead_time_days }} day(s)</p>
        @if($item->compatible_devices)<p style="overflow-wrap:anywhere">Supplier-provided compatibility: {{ $item->compatible_devices }}</p>@endif
        <a class="btn" href="{{ route('ra.wholesale.product.cards.show', $item->id) }}">View product details</a> <a class="btn" href="{{ route('ra.wholesale.orders.buyer') }}">Request enquiry</a>
      </article>
    @empty
      <div class="card" style="grid-column:1/-1">No approved accessories match these filters. <a href="{{ route('ra.wholesale.accessories.filters') }}">Clear filters</a>.</div>
    @endforelse
  </div>
  <div style="margin:16px 0">{{ $products->links() }}</div>
  <p style="font-size:13px;color:#64748b">Search results are informational. No physical stock hold, paid order, VAT invoice or payment occurs.</p>
</div>
@endsection
