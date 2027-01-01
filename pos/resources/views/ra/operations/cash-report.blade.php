@extends('ra.layout')
@section('title', 'Till report')
@section('topbar', 'Till report')
@section('content')
<div class="no-print">@include('ra.operations.partials.retail_nav', ['active'=>'till'])</div>
@php
    $closed = $summary['status'] === 'closed';
    $raCounts = \App\Services\Till\RaTillCare::counts((int) $summary['shop_id'], (int) $summary['session_id']);
    $money = fn ($pence) => $pence === null ? '—' : ($pence < 0 ? '−' : '').'£'.number_format(abs($pence) / 100, 2);
@endphp
<style>
    #cash-report .report-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 28px;margin:0 0 20px}
    #cash-report dt{font-size:12px;color:#64748b}#cash-report dd{margin:2px 0 0;font-weight:700;overflow-wrap:anywhere}
    #cash-report .report-amount{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
    #cash-report .report-total{font-weight:800;background:#f3f7fc}
    #cash-report .report-note{white-space:pre-wrap;overflow-wrap:anywhere}
    @media(max-width:600px){#cash-report .report-details{grid-template-columns:1fr}}
    @media print{.sidebar,.topbar,.no-print,dialog{display:none!important}.app,.work{display:block!important}.page{max-width:none;padding:0}.card{box-shadow:none;border:1px solid #bbb}body{background:#fff;color:#000}#cash-report th,#cash-report td{color:#000}#cash-report tr{break-inside:avoid}.pagehead{break-after:avoid}}
</style>
@include('ra.operations.partials.document_printer', ['receiptPage' => false])
<article id="cash-report" data-session-id="{{ $summary['session_id'] }}">
    <div class="pagehead">
        <div>
            <div class="eyebrow">Till report</div>
            <h1>{{ $closed ? 'Z report' : 'Cash session summary' }} #{{ $summary['session_id'] }}</h1>
            <p class="retail-intro">{{ $closed ? 'This till is closed. These are its saved closing figures.' : 'Open session — provisional figures until the till is counted and closed.' }}</p>
        </div>
        <div class="actions no-print">
            <a class="btn soft" href="{{ route('ra.financial') }}">Back to Till</a>
            <button class="btn" type="button" onclick="window.print()">Print report</button>
        </div>
    </div>
    @if($closed && $summary['variance_pence'] !== null && (int)$summary['variance_pence'] !== 0)
        <div class="retail-warning" role="note" id="retail-cash-difference">
            <strong>Review the recorded cash difference: {{ $money($summary['variance_pence']) }}.</strong>
            <p>Compare the saved cash count with the activity below. This figure is the counted cash minus expected cash; this page does not change the saved report.</p>
        </div>
    @endif
    @if(!$summary['breakdown_available'])
        <div class="retail-warning" role="note" id="retail-cash-missing-breakdown">
            <strong>Detailed activity is unavailable for this earlier till.</strong>
            <p>Only the original closing totals were saved for this session. The detailed sales, refunds and movement breakdown is unavailable. A dash is an unavailable figure, not zero.</p>
        </div>
    @endif
    <div class="retail-stats no-print">
        <div class="retail-stat"><span>Expected cash</span><strong>{{ $money($summary['expected_pence']) }}</strong></div>
        <div class="retail-stat"><span>Counted cash</span><strong>{{ $money($summary['counted_pence']) }}</strong><span>{{ $summary['counted_pence'] === null ? 'Not recorded' : 'Saved cash count' }}</span></div>
        <div class="retail-stat"><span>Recorded difference</span><strong>{{ $money($summary['variance_pence']) }}</strong><span>{{ $summary['variance_pence'] === null ? 'Not recorded' : 'Counted minus expected' }}</span></div>
    </div>
    <div class="card">
        <dl class="report-details">
            <div><dt>Shop</dt><dd>{{ $summary['shop_name'] ?? 'Shop #'.$summary['shop_id'] }} (#{{ $summary['shop_id'] }})</dd></div>
            <div><dt>Branch</dt><dd>{{ $summary['branch_name'] ?? 'Branch #'.$summary['branch_id'] }} (#{{ $summary['branch_id'] }})</dd></div>
            @if($raCounts['open']->till_name ?? null)<div><dt>Till</dt><dd>{{ $raCounts['open']->till_name }}</dd></div>@endif
            <div><dt>Opened</dt><dd>{{ $summary['opened_at'] }}</dd></div>
            <div><dt>{{ $closed ? 'Closed' : 'Figures as of' }}</dt><dd>{{ $closed ? $summary['closed_at'] : $summary['as_of'] }}</dd></div>
        </dl>
        @if($summary['breakdown_available'] && ($summary['basis'] ?? '') === 'legacy_timestamps_with_session_movements')
            <p class="retail-muted">This earlier session uses cash sales and completed refunds recorded between its opening and closing times, plus cash movements recorded against this session.</p>
        @endif
        @if($raCounts->contains(fn ($c) => $c->counts))
        <h2>Notes and coins</h2>
        <div class="table-wrap"><table aria-label="Notes and coins counted"><thead><tr><th>Note or coin</th><th class="report-amount">At opening</th><th class="report-amount">At closing</th></tr></thead><tbody>
        @foreach(\App\Services\Till\RaTillCare::CASH as $p => $n)@if(($raCounts['open']->counts[$p] ?? 0) || ($raCounts['close']->counts[$p] ?? 0))<tr><td>{{ $n }}</td>@foreach(['open','close'] as $m)<td class="report-amount">{{ isset($raCounts[$m]->counts[$p]) ? $raCounts[$m]->counts[$p].' = '.$money($p * $raCounts[$m]->counts[$p]) : '—' }}</td>@endforeach</tr>@endif @endforeach
        </tbody></table></div>
        @endif
        <h2>Cash activity and closing figures</h2>
        <div class="table-wrap">
            <table aria-label="Cash session totals in GBP">
                <thead><tr><th>Cash activity</th><th class="report-amount">Amount (GBP)</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Opening cash</th><td class="report-amount">{{ $money($summary['opening_pence']) }}</td></tr>
                    <tr><th scope="row">Cash sale payments received</th><td class="report-amount">{{ $money($summary['cash_sales_pence']) }}</td></tr>
                    <tr><th scope="row">Cash refunds paid</th><td class="report-amount">{{ $money($summary['cash_refunds_pence'] === null ? null : -$summary['cash_refunds_pence']) }}</td></tr>
                    <tr><th scope="row">Other cash in</th><td class="report-amount">{{ $money($summary['cash_in_pence']) }}</td></tr>
                    <tr><th scope="row">Other cash out</th><td class="report-amount">{{ $money($summary['cash_out_pence'] === null ? null : -$summary['cash_out_pence']) }}</td></tr>
                    <tr class="report-total"><th scope="row">Expected cash</th><td class="report-amount">{{ $money($summary['expected_pence']) }}</td></tr>
                    <tr><th scope="row">Counted cash</th><td class="report-amount">{{ $money($summary['counted_pence']) }}</td></tr>
                    <tr class="report-total"><th scope="row">Recorded difference (counted − expected)</th><td class="report-amount">{{ $money($summary['variance_pence']) }}</td></tr>
                </tbody>
            </table>
        </div>
        @if(!$closed)<p class="tiny">Counted cash and its difference from expected cash are recorded when this session closes.</p>@endif
        @if(!empty($summary['closing_notes']))<h2 style="margin-top:20px">Closing notes</h2><p class="report-note">{{ $summary['closing_notes'] }}</p>@endif
        <p class="tiny" style="margin-top:18px">This report covers recorded cash activity. Card and bank-transfer records are excluded. Recording a movement does not transfer funds.</p>
    </div>
</article>
@endsection
