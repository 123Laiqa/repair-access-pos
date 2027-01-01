@extends('layout')
@section('content')
<h1>Sales intake: identity review</h1>
<p>These requests have not been matched or linked to a customer. Verify identity before creating or linking records; do not send marketing or grant portal access from this queue.</p>
@foreach ($items as $item)
<div class="card">
<h2>{{ $item['kind'] }} · {{ $item['id'] }}</h2>
<p>{{ $item['data']['business'] }} · {{ $item['data']['contact'] }}</p>
<p>{{ $item['data']['email'] }} · {{ $item['data']['phone'] ?? '' }}</p>
<p>{{ $item['data']['message'] ?? '' }}</p>
<p>Source: {{ $item['source'] }} @if(isset($item['data']['shop_id'])) · Shop {{ $item['data']['shop_id'] }} @endif</p>
</div>
@endforeach
{{ $items->links() }}
@endsection
