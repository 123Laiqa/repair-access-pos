@extends('ra.layout')
@section('title','Catalogue Management')
@section('topbar','Catalogue Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">STORE CATALOGUE</div><h1>Catalogue Management</h1><p class="sub">One device library, shared across repairs, buying and selling. Accessories can link to any number of models.</p></div></div>
<div class="grid two">
@if(\App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'shared-catalogue'))
<a class="card" href="{{ route('ra.master.available') }}"><h2>Shared device catalogue →</h2><p>Browse published models and enable them for your shop.</p></a>
@endif
@if(\App\Services\DevicePricing\RaReferencePrices::enabled() && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'device-pricing') && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
<a class="card" href="{{ route('ra.device-pricing') }}"><h2>£ Device buying &amp; selling prices →</h2><p>Set buyback offers and selling prices beside reference prices, preview changes and undo them.</p></a>
@endif
<a class="card" href="{{ route('ra.category.manager') }}"><h2>▧ Category Images →</h2><p>Add optional thumbnails to categories and subcategories.</p></a>
<a class="card" href="{{ route('ra.catalog2.library') }}"><h2>▣ Device Types, Brands & Models →</h2><p>Manage the device hierarchy once, for all store operations.</p></a>
<a class="card" href="{{ route('ra.catalog2.repairs') }}"><h2>⚒ Repair Services →</h2><p>Add model-specific repair services and prices using the existing repair catalogue.</p></a>
<a class="card" href="{{ route('ra.retail.index') }}"><h2>▤ Buy From Us →</h2><p>Configure retail device SKUs, grades, colours, storage and selling prices.</p></a>
<a class="card" href="{{ route('ra.sell.index') }}"><h2>⇄ Sell To Us →</h2><p>Record customer device purchases. Trade-in valuation rules are a future development phase.</p></a>
<a class="card" href="{{ route('ra.accessory.manage') }}"><h2>◉ Accessories →</h2><p>Link saved accessories to zero, one or multiple device models. Add new accessory SKUs via the existing product form.</p></a>
<a class="card" href="{{ route('ra.junk.index') }}"><h2>▤ All Junk →</h2><p>Review and restore junked items from all four catalogue modules.</p></a>

</div>

<div class="panel"><div class="panel-body"><a href="{{ route('ra.catalog.sprint.review') }}"><strong>K01–K10 sprint review</strong></a> — ten existing catalogue modules, route and schema readiness.</div></div>
@endsection
