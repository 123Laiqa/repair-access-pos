@extends('ra.layout')
@section('title', 'Manage Features')
@section('topbar', 'Manage Features')
@section('content')
<h1>Manage Features</h1>
<p class="sub">Plans control which shop modules are available; owners can switch included modules on or off. Removing a plan entitlement disables the module without deleting records.</p>
<section class="card">
    <h2>Feature plans</h2>
    @foreach($plans as $plan)
        <details><summary>{{ $plan->name }}{{ (int) $plan->id === \App\Support\RaShopFeatures::DEFAULT_PLAN ? ' · default for unassigned shops' : '' }}</summary>
            <p>Saving a plan changes access for every shop using it.</p>
            @include('ra.features.plan', ['plan' => $plan])
        </details>
    @endforeach
    <details><summary>Create a plan</summary>@include('ra.features.plan', ['plan' => null])</details>
</section>
<section class="card">
    <h2>Shop assignments</h2>
    @forelse($shops as $shop)
        <form method="POST" action="{{ route('ra.features.assign', $shop->id) }}" style="margin:1em 0">@csrf
            <label><strong>{{ $shop->name }}</strong>
                <select name="plan_id" aria-label="Plan for {{ $shop->name }}">
                    @foreach($plans as $plan)
                        <option value="{{ $plan->id }}" @selected((int) ($shop->plan_id ?? \App\Support\RaShopFeatures::DEFAULT_PLAN) === (int) $plan->id)>{{ $plan->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn light">Save assignment</button>
        </form>
    @empty<p>No shops yet.</p>@endforelse
    {{ $shops->links() }}
</section>
@endsection
