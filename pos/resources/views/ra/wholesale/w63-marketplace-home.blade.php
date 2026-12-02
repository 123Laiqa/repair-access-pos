@extends('ra.layout')
@section('title','Wholesale Marketplace')
@section('content')
<div style="max-width:1160px;margin:0 auto">
  <div class="eyebrow">W63 / WHOLESALE MARKETPLACE / W04 HOME</div>
  <h1>Wholesale Marketplace</h1>
  <p style="color:#64748b;max-width:790px">Browse approved wholesale suppliers for replacement parts and accessories. These are non-binding enquiries, not checkout or warehouse stock reservations. Prices and quantities are supplier-reported.</p>
  <section class="card" style="margin:18px 0;padding:24px">
    <h2 style="margin:0 0 14px;font-size:20px">What are you looking for?</h2>
    <form method="GET" action="{{ route('ra.wholesale.catalogue.browse') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
      <label style="flex:3;min-width:230px">Search name, SKU or supplier
        <input type="search" name="q" maxlength="100" placeholder="Search screens, batteries, cables..." style="display:block;width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:10px;margin-top:7px">
      </label>
      <label style="flex:1;min-width:150px">Category
        <select name="category" style="display:block;width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:10px;margin-top:7px">
          <option value="">Everything</option><option value="parts">Parts</option><option value="accessories">Accessories</option>
        </select>
      </label>
      <button class="btn" type="submit" style="padding:12px 22px">Search wholesale</button>
    </form>
  </section>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:15px;margin:20px 0">
    <a class="card" href="{{ route('ra.wholesale.parts.filters') }}" style="display:block;text-decoration:none;color:inherit;padding:24px;border:1px solid #dce8f6">
      <div style="font-size:27px" aria-hidden="true">🔧</div><h2 style="margin:12px 0 6px;font-size:20px">Replacement Parts</h2>
      <p style="color:#64748b;margin:0">Screens, batteries and repair components</p><p style="font-weight:700;margin:14px 0 0">{{ number_format($partsCount) }} approved listings →</p>
    </a>
    <a class="card" href="{{ route('ra.wholesale.accessories.filters') }}" style="display:block;text-decoration:none;color:inherit;padding:24px;border:1px solid #dce8f6">
      <div style="font-size:27px" aria-hidden="true">🎧</div><h2 style="margin:12px 0 6px;font-size:20px">Accessories</h2>
      <p style="color:#64748b;margin:0">Cables, cases and compatible accessories</p><p style="font-weight:700;margin:14px 0 0">{{ number_format($accessoriesCount) }} approved listings →</p>
    </a>
  </div>
  <section class="card" style="margin:18px 0">
    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center"><h2 style="margin:0">Recently approved &amp; available to browse</h2><a href="{{ route('ra.wholesale.catalogue.browse') }}">Browse all listings →</a></div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:18px">
      @forelse($featured as $item)
      <article style="border:1px solid #e2e8f0;border-radius:10px;padding:17px;min-width:0">
        <div style="font-size:12px;color:#64748b">{{ ucfirst($item->category) }} · SKU {{ $item->sku }}</div>
        <h3 style="font-size:17px;overflow-wrap:anywhere;margin:9px 0">{{ $item->name }}</h3>
        <strong>£{{ number_format((float)$item->unit_price,2) }}</strong> / unit
        <p style="font-size:13px;color:#475569;margin:10px 0">{{ $item->supplier_name }} · MOQ {{ $item->min_order_quantity }}<br>Reported quantity: {{ $item->available_quantity }} · Lead: {{ $item->lead_time_days }} day(s)</p>
        <a href="{{ route('ra.wholesale.product.cards.show', $item->id) }}" style="font-size:14px;margin-right:12px">View details →</a> <a href="{{ route('ra.wholesale.orders.buyer') }}" style="font-size:14px">Open enquiry page →</a>
      </article>
      @empty
      <p style="color:#64748b">No approved supplier products are currently available. Please check back later.</p>
      @endforelse
    </div>
  </section>
  <p style="color:#64748b;font-size:13px">Marketplace listings are not guaranteed warehouse stock. Sending an enquiry does not place a paid order, issue a VAT invoice, or reserve items.</p>
</div>
@endsection
