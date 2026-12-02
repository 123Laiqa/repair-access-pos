@extends('ra.layout')
@section('title', 'Sale Void Review')
@section('topbar', 'Sale void review')
@section('content')
<div class="pagehead">
    <div>
        <div class="eyebrow">Returns &amp; payments</div>
        <h1>Sale Void Review</h1>
        <p class="sub">Review recent requests for your branches. The shop owner can withdraw a pending request.</p>
    </div>
    <a class="btn light" href="{{ route('ra.financial') }}">Back to Financial</a>
</div>
<div class="notice" style="background:#fff6dc;color:#654700;border-color:#f0dfac">
    <strong>Need to reverse a completed sale?</strong> Open its receipt in Returns, inspect the returned items and record the refund. This keeps the original receipt and creates a credit note for the refund.
</div>
@if(session('financial_success'))<div class="notice">{{ session('financial_success') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<div class="card">
    <strong>{{ $items->count() }}</strong> accessible void request(s) shown · <strong>{{ $flagged }}</strong> with return/refund activity. Maximum latest 100 requests.
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>Request</th><th>Sale</th><th>Branch</th><th>Amount</th><th>Status</th><th>Reason</th><th>Next step</th></tr></thead>
            <tbody>
            @forelse($items as $item)
                <tr>
                    <td>#{{ $item->id }}<br><small>{{ $item->created_at }}</small></td>
                    <td><a href="{{ route('ra.financial.void-impact', $item->ra_sale_id) }}">#{{ $item->ra_sale_id }} — Impact review</a><br><small>Sale: {{ $item->sale_status }}</small></td>
                    <td>{{ $item->branch_name }}</td>
                    <td>£{{ number_format($item->total_pence / 100, 2) }}</td>
                    <td>{{ $item->status }}</td>
                    <td>{{ $item->reason }}</td>
                    <td>{{ $item->review_note }}<br><small>Returns: {{ $item->return_count }} · Refunds: {{ $item->refund_count }}</small>
                        <p><a href="{{ route('ra.returns.index', ['receipt' => 'RA-'.$item->ra_sale_id]) }}">Open in Returns</a></p>
                        @if($item->status === 'pending' && auth()->user()->ra_role === 'owner' && config('ra_financial.actions_enabled', false))
                        <form method="POST" action="{{ route('ra.financial.void.cancel', $item->id) }}">
                            @csrf
                            <label for="void-cancel-reason-{{ $item->id }}">Reason for withdrawing</label>
                            <input id="void-cancel-reason-{{ $item->id }}" name="reason" type="text" minlength="5" maxlength="500" required>
                            <button class="btn light" type="submit">Withdraw request</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No accessible sale void requests yet. This is expected when none have been submitted.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="notice">Withdrawing a request retains the original sale, payment and stock history. Complete any required refund from Returns.</div>
@endsection
