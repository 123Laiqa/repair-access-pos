@extends('ra.layout')
@section('title','Wholesale Catalogue')
@section('content')
<div style="max-width:1150px;margin:auto">
  <div class="eyebrow">W29 / WHOLESALE MARKETPLACE / PRODUCT DISCOVERY</div>
  <h1>Wholesale Catalogue</h1>
  <p style="color:#64748b">Approved supplier listings only. <strong>Enquiries only:</strong> no checkout, stock reservation, payment, VAT invoice or shipment. Prices and reported availability are not verified warehouse inventory.</p>
  <section class="card" style="margin:16px 0">
    <h2 style="font-size:18px;margin-bottom:14px">Find wholesale products</h2>
    <form method="GET" action="{{ route('ra.wholesale.catalogue.browse') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px;align-items:end">
      <label style="display:flex;flex-direction:column;gap:6px"><span>Search name, SKU or supplier</span>
        <input type="search" name="q" maxlength="100" value="{{ $filters['q'] }}" placeholder="e.g. charging port" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px"></label>
      <label style="display:flex;flex-direction:column;gap:6px"><span>Category</span>
        <select name="category" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px">
          <option value="">All categories</option><option value="parts" @selected($filters['category']==='parts')>Parts</option><option value="accessories" @selected($filters['category']==='accessories')>Accessories</option>
        </select></label>
      <label style="display:flex;flex-direction:column;gap:6px"><span>Sort</span>
        <select name="sort" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px">
          @foreach(['newest'=>'Newest first','price_low'=>'Price: low to high','price_high'=>'Price: high to low','name'=>'Product name (A–Z)','lead_time'=>'Fastest reported lead time','stock_high'=>'Highest reported quantity'] as $sortKey=>$sortLabel)
            <option value="{{ $sortKey }}" @selected($filters['sort']===$sortKey)>{{ $sortLabel }}</option>
          @endforeach
        </select></label>
      <label style="display:flex;flex-direction:column;gap:6px"><span>Min price (£)</span>
        <input type="number" min="0" max="999999.99" step="0.01" name="min_price" value="{{ $filters['min_price'] }}" placeholder="0.00" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px"></label>
      <label style="display:flex;flex-direction:column;gap:6px"><span>Max price (£)</span>
        <input type="number" min="0" max="999999.99" step="0.01" name="max_price" value="{{ $filters['max_price'] }}" placeholder="Any" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px"></label>
      <label style="display:flex;align-items:center;gap:8px;padding-bottom:10px">
        <input type="checkbox" name="available" value="1" @checked($filters['available']==='1')> Supplier reports availability</label>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <button class="btn" type="submit">Apply filters</button>
        <a href="{{ route('ra.wholesale.catalogue.browse') }}" style="padding:10px">Reset</a>
      </div>
    </form>
    @if($errors->any())<p role="alert" style="color:#b91c1c">{{ $errors->first() }}</p>@endif
  </section>
  <p style="color:#64748b;margin:16px 0">{{ number_format($products->total()) }} approved matching listing(s) · Showing {{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }}</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px">
    @forelse($products as $p)
      <section class="card" style="margin:0;min-width:0">
        <h2 style="font-size:18px;overflow-wrap:anywhere">{{ $p->name }}</h2>
        <p style="color:#64748b;overflow-wrap:anywhere">{{ ucfirst($p->category) }} · SKU {{ $p->sku }}</p>
        <p><strong>£{{ number_format((float)$p->unit_price, 2) }}</strong> per unit</p>
        <p style="font-size:14px">Supplier: {{ $p->supplier_shop }}</p>
        <p style="font-size:14px">MOQ {{ $p->min_order_quantity }} · Reported quantity {{ $p->available_quantity }} · Lead time {{ $p->lead_time_days }} day(s)</p>
        @if($p->description)<p style="font-size:14px;overflow-wrap:anywhere">{{ $p->description }}</p>@endif
        <a href="{{ route('ra.wholesale.orders.buyer') }}" class="btn" style="display:inline-block;margin-top:6px">Request enquiry</a>
      </section>
    @empty
      <section class="card" style="grid-column:1/-1">No approved products match these filters. Try a different search or <a href="{{ route('ra.wholesale.catalogue.browse') }}">clear filters</a>.</section>
    @endforelse
  </div>
  <div style="margin:20px 0">{{ $products->links() }}</div>
</div>
@endsection
