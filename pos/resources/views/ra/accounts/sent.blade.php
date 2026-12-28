@extends('ra.layout')
@section('title', 'Invoices sent')
@section('topbar', 'Invoices sent')
@section('content')
<div class="pagehead"><div><h1>Invoices sent</h1><p class="sub">Who was sent an invoice, how and by whom.</p></div></div>
@include('ra.phones._nav')
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>When</th><th>Sale</th><th>Customer</th><th>How</th><th>To</th><th>By</th></tr></thead><tbody>
@forelse($page as $x)<tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($x->created_at, 'UTC')->setTimezone('Europe/London')->format('d M y, H:i') }}</td><td><a href="{{ route('ra.sales.show', $x->ra_sale_id) }}">#{{ $x->ra_sale_id }}</a></td><td>{{ $x->customer ?? 'Walk-in' }}</td><td>{{ ['email' => ['sent' => 'Emailed', 'failed' => 'Email failed'][$x->status] ?? 'Email started', 'whatsapp' => 'WhatsApp opened', 'group' => 'WhatsApp group opened'][$x->how] ?? $x->how }}</td><td>{{ $x->sent_to }}</td><td>{{ $x->person }}</td></tr>
@empty<tr><td colspan="6">Nothing sent yet.</td></tr>@endforelse</tbody></table></div><div class="ph-hide" style="margin-top:12px">{{ $page->links() }}</div><p class="tiny">WhatsApp opens with the message ready. We can't see whether it was then sent.</p></div>
@endsection
