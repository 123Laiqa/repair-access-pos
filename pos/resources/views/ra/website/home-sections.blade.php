@extends('ra.layout')
@section('title', 'Buy homepage')
@section('topbar', 'Buy homepage')
@section('content')
<h1>Buy homepage</h1>
@if(\App\Support\RaDedicatedStorefront::brandedStaff(request()) && auth()->user()?->ra_role === 'owner')
<p><a href="{{ route('ra.website.page-copy') }}">Edit website homepage text</a> · <a href="/">View customer website</a></p>
@endif
<p><a href="{{ route('ra.features.shop') }}">Manage Features</a></p>
<p class="sub">Choose products for each collection on your website. Only in-stock, website-published Buy products appear to customers.</p>
<div class="grid two">
@foreach($sections as $key => $section)
    <section class="card">
        <h2>{{ $section['name'] }}</h2>
        <p><strong>{{ $section['manual'] ? 'Manual' : 'Automatic' }}</strong>
            · {{ count($section['ids']) }} of {{ $section['limit'] }} products selected</p>
        @if($key === 'more_than_phones')<p>This collection features devices other than mobile phones.</p>@endif
        @if($section['manual'] && !$section['ids'])<p>This collection has no products. Add a product below to show it here.</p>@endif
        @if(!$section['manual'])<p>Your website chooses products automatically. Your manual selections are saved.</p>@endif
        <form method="POST" action="{{ route('ra.website.home-sections.update', $key) }}">
            @csrf
            <input type="hidden" name="action" value="mode">
            <input type="hidden" name="mode" value="{{ $section['manual'] ? 'auto' : 'manual' }}">
            <input type="hidden" name="revision" value="{{ $section['revision'] }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="page" value="{{ $products->currentPage() }}">
            <button class="btn light">{{ $section['manual'] ? 'Use automatic selection' : 'Use manual selection' }}</button>
        </form>
        @if($section['ids'])
        <ol>
        @foreach($section['ids'] as $index => $id)
            <li>
                <strong>{{ $names[$id] ?? 'Unavailable product' }}</strong>
                <form method="POST" action="{{ route('ra.website.home-sections.update', $key) }}">
                    @csrf
                    <input type="hidden" name="product" value="{{ $id }}">
                    <input type="hidden" name="revision" value="{{ $section['revision'] }}">
                    <input type="hidden" name="q" value="{{ $search }}">
                    <input type="hidden" name="page" value="{{ $products->currentPage() }}">
                    @if(count($section['ids']) > 1)
                        <label for="{{ $key }}-{{ $id }}">Position</label>
                        <select name="position" id="{{ $key }}-{{ $id }}">
                            @foreach($section['ids'] as $i => $_)
                                <option value="{{ $i + 1 }}" @selected($i === $index)>{{ $i + 1 }}</option>
                            @endforeach
                        </select>
                        <button class="btn light" name="action" value="move">Move</button>
                    @endif
                    <button class="btn light" name="action" value="remove">Remove</button>
                </form>
            </li>
        @endforeach
        </ol>
        @endif
    </section>
@endforeach
</div>
<section class="card">
    <h2>Add products</h2>
    <p>Choose active Buy products with a catalogue model, category and website visibility. Adding a product switches that collection to manual. Products with no available stock reappear when stock returns.</p>
    <form method="GET" action="{{ route('ra.website.home-sections') }}">
        <label for="home-product-search">Product name or SKU</label>
        <input type="search" name="q" id="home-product-search" maxlength="120" value="{{ $search }}">
        <button class="btn light">Search</button>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th scope="col">Product</th><th scope="col">Device type</th><th scope="col">Add to collection</th></tr></thead>
        <tbody>
        @forelse($products as $product)
            <tr>
                <td>{{ $product->name }}<div>{{ $product->sku }}</div></td>
                <td>{{ $product->device_type }}</td>
                <td>
                    @foreach($sections as $key => $section)
                        @if(\App\Services\StorefrontHomeSections::eligibleType($key, $product->device_type))
                            @if(in_array($product->id, $section['ids'], true))
                                <div>{{ $section['name'] }} · Selected</div>
                            @elseif(count($section['ids']) < $section['limit'])
                                <form method="POST" action="{{ route('ra.website.home-sections.update', $key) }}">
                                    @csrf
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product" value="{{ $product->id }}">
                                    <input type="hidden" name="revision" value="{{ $section['revision'] }}">
                                    <input type="hidden" name="q" value="{{ $search }}">
                                    <input type="hidden" name="page" value="{{ $products->currentPage() }}">
                                    <button class="btn light" aria-label="Add {{ $product->name }} to {{ $section['name'] }}">{{ $section['name'] }}</button>
                                </form>
                            @else
                                <div>{{ $section['name'] }} · Full</div>
                            @endif
                        @endif
                    @endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="3">No matching website-published Buy products.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $products->links() }}
</section>
@endsection
