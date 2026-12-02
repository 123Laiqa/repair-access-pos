@extends('ra.layout')
@section('title','Wholesale Parts Filters')
@section('content')
<div style="max-width:1180px;margin:0 auto">
  <div class="eyebrow">W65 / W05 / WHOLESALE REPLACEMENT PARTS</div>
  <h1>Find Replacement Parts</h1>
  <p style="color:#64748b">Approved suppliers and active Parts listings only. Brand, model and part-type fields currently search supplier descriptions and @if($hasDetails) approved compatibility text.@else product names.@endif This is <strong>text-based discovery, not verified device compatibility</strong>. Grade only uses approved product metadata.</p>
  <section class="card" style="margin:16px 0;padding:22px">
    <h2 style="font-size:19px;margin:0 0 15px">Parts filters</h2>
    <form method="GET" action="{{ route('ra.wholesale.parts.filters') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:12px;align-items:end">
      <label>Keyword / SKU <input type="search" name="q" maxlength="100" value="{{ $filters['q'] }}" placeholder="Screen, SKU..." style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Device brand (text) <input type="search" name="brand" maxlength="60" value="{{ $filters['brand'] }}" placeholder="Apple, Samsung..." style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Device model (text) <input type="search" name="model" maxlength="80" value="{{ $filters['model'] }}" placeholder="iPhone 15..." style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Part type (text) <input type="search" name="part_type" maxlength="80" value="{{ $filters['part_type'] }}" placeholder="Battery, screen..." style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Approved grade <select name="grade" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"><option value="">Any grade</option>@foreach(['new'=>'New','a'=>'A','b'=>'B','c'=>'C','refurbished'=>'Refurbished','used'=>'Used','not_applicable'=>'Not applicable'] as $key=>$name)<option value="{{ $key }}" @selected($filters['grade']===$key)>{{ $name }}</option>@endforeach</select></label>
      <label>Min price (£) <input type="number" name="min_price" min="0" max="999999.99" step="0.01" value="{{ $filters['min_price'] }}" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Max price (£) <input type="number" name="max_price" min="0" max="999999.99" step="0.01" value="{{ $filters['max_price'] }}" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px"></label>
      <label>Sort <select name="sort" style="display:block;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin-top:6px">@foreach(['newest'=>'Newest','price_low'=>'Lowest price','price_high'=>'Highest price','stock_high'=>'Highest reported quantity','name'=>'Product name'] as $key=>$name)<option value="{{ $key }}" @selected($filters['sort']===$key)>{{ $name }}</option>@endforeach</select></label>
      <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="available" value="1" @checked($filters['available']==='1')> Supplier reports quantity above zero</label>
      <div style="display:flex;gap:9px;flex-wrap:wrap;align-items:center"><button class="btn" type="submit">Apply filters</button><a href="{{ route('ra.wholesale.parts.filters') }}">Reset</a></div>
    </form>
    @if($errors->any())<p role="alert" style="color:#b91c1c">{{ $errors->first() }}</p>@endif
  </section>
  <p style="color:#64748b;margin:16px 0">{{ number_format($products->total()) }} approved parts listing(s) · Showing {{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }}</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(285px,1fr));gap:14px">
    @forelse($products as $part)
      <article class="card" style="margin:0">
        <h2 style="font-size:18px;margin-top:0">{{ $part->name }}</h2>
        <p style="color:#64748b">SKU {{ $part->sku }}</p>
        <p><strong>£{{ number_format((float)$part->unit_price,2) }}</strong> / unit</p>
        <p>Supplier: {{ $part->supplier_name }}</p>
        <p>MOQ {{ $part->min_order_quantity }} · Reported quantity {{ $part->available_quantity }} · {{ $part->lead_time_days }} day(s) lead</p>
        @if($part->condition_grade)<p>Approved grade: <strong>{{ strtoupper($part->condition_grade) }}</strong></p>@endif
        @if($part->compatible_devices)<p style="overflow-wrap:anywhere">Supplier-provided compatibility: {{ $part->compatible_devices }}</p>@endif
        <a class="btn" href="{{ route('ra.wholesale.product.cards.show', $part->id) }}">View product details</a> <a class="btn" href="{{ route('ra.wholesale.orders.buyer') }}">Request enquiry</a>
      </article>
    @empty
      <div class="card" style="grid-column:1/-1">No approved replacement parts match these filters. <a href="{{ route('ra.wholesale.parts.filters') }}">Clear filters</a>.</div>
    @endforelse
  </div>
  <div style="margin:16px 0">{{ $products->links() }}</div>
  <p style="font-size:13px;color:#64748b">Search results are informational. No stock reservation, order placement, VAT invoice, or payment occurs.</p>
</div>
@endsection
