@extends('ra.layout')
@section('title', 'Draft sales')
@section('topbar', 'Draft sales')
@section('content')
<div class="pagehead"><div><h1>Draft sales</h1><p class="sub">Sales you started and have not finished. The phones stay in stock until you take payment. A draft nobody opens for {{ \App\Services\Phones\PhoneDrafts::KEEP }} days is removed.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.sale') }}">New bulk sale</a></div></div>
@include('ra.phones._nav')
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>Customer</th><th class="ph-num">Items</th><th class="ph-num">Total</th><th>By</th><th>Last changed</th><th class="ph-hide"></th></tr></thead><tbody>
@forelse($drafts as $d)<tr><td><a href="{{ route('ra.phones.sale', ['draft' => $d->id]) }}">{{ $d->customer ?? 'Walk-in' }}</a>@if($d->corrects_sale_id)<div class="tiny">Correcting sale #{{ $d->corrects_sale_id }}</div>@endif</td><td class="ph-num">{{ $d->items }}</td><td class="ph-num">{{ \App\Services\Phones\PhoneTrade::money((int) $d->pence) }}</td><td>{{ $d->person }}</td><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($d->updated_at, 'UTC')->setTimezone('Europe/London')->format('d M y, H:i') }}</td>
<td class="ph-hide"><div class="ph-row" style="flex-wrap:nowrap"><a class="btn soft" href="{{ route('ra.phones.sale', ['draft' => $d->id]) }}">Open</a><a class="btn soft" href="{{ route('ra.phones.draft', $d->id) }}" target="_blank" rel="noopener">Print</a><form method="post" action="{{ route('ra.phones.draft.delete', $d->id) }}" onsubmit="return confirm('Remove this draft?')">@csrf @method('DELETE')<button class="btn soft">Remove</button></form></div></td></tr>
@empty<tr><td colspan="6">No drafts. A bulk sale is kept here by itself as soon as you scan the first phone.</td></tr>@endforelse</tbody></table></div></div>
@endsection
