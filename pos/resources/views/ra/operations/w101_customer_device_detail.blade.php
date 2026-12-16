@extends('ra.layout')
@section('title','Customer device')
@section('topbar','Customer device record')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Customer Devices</div><h1>{{ $device->device_brand }} {{ $device->device_model }}</h1><p class="sub">Customer: {{ $customer->name }} · Device #{{ $device->id }}</p></div><div><a class="btn" href="{{ route('ra.w101.devices.index') }}">Back to devices</a></div></div>
@if(session('message'))<div class="card" style="margin-bottom:14px;color:#176c47">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card" style="margin-bottom:14px;color:#b42318">{{ $errors->first() }}</div>@endif
<div class="card" style="padding:20px;margin-bottom:18px"><h2>Edit registered device</h2><form method="POST" action="{{ route('ra.w101.devices.update',$device->id) }}">@csrf @method('PATCH')<input type="hidden" name="ra_customer_id" value="{{ $device->ra_customer_id }}"><input type="hidden" name="ra_branch_id" value="{{ $device->ra_branch_id }}"><div class="form-grid"><div class="field"><label>Brand</label><input name="device_brand" maxlength="100" required value="{{ old('device_brand',$device->device_brand) }}"></div><div class="field"><label>Model</label><input name="device_model" maxlength="130" required value="{{ old('device_model',$device->device_model) }}"></div><div class="field"><label>IMEI / Serial</label><input data-camera-scan name="imei_serial" maxlength="120" value="{{ old('imei_serial',$device->imei_serial) }}"></div><div class="field"><label>Notes</label><textarea name="notes" maxlength="1500">{{ old('notes',$device->notes) }}</textarea></div></div><button class="btn btn-primary" type="submit">Save device details</button></form>
<form method="POST" action="{{ route('ra.w101.devices.toggle',$device->id) }}" style="margin-top:12px">@csrf<button class="btn" type="submit">{{ $device->is_active ? 'Archive device' : 'Restore device' }}</button></form><p class="sub">Archive does not delete records or modify historic repairs.</p></div>
@if(!trim((string)$device->imei_serial))
<div class="notice">Add an IMEI or serial to link exact sale, repair and warranty records. Records are matched to this customer and branch; a matching brand or model alone is not enough.</div>
@endif

<div class="card" id="device-sales">
    <h2>Retail sale history</h2>
    <p class="sub">Sales linked to this customer, branch and IMEI or serial. Item names and amounts come from the recorded sale lines.</p>
    @if(trim((string)$device->imei_serial))
        <p class="tiny">{{ $saleHistory->total() }} {{ $saleHistory->total()===1 ? 'sale line' : 'sale lines' }}</p>
        <div class="table-wrap"><table>
            <thead><tr><th>Sale</th><th>Recorded item</th><th>Line total</th><th>Status</th><th>Date</th><th>Receipt</th></tr></thead>
            <tbody>
            @forelse($saleHistory as $sale)
                <tr><td>#{{ $sale->sale_id }}</td><td>{{ $sale->product_name }}<div class="tiny">{{ $sale->sku }} · Qty {{ $sale->quantity }}</div></td>
                    <td>£{{ number_format($sale->line_pence/100,2) }}</td><td>{{ ucfirst(str_replace('_',' ',$sale->status)) }}</td>
                    <td>{{ $sale->sold_at }}</td><td><a href="{{ route('ra.sales.show',$sale->sale_id) }}">Open receipt</a></td></tr>
            @empty
                <tr><td colspan="6">{{ $saleHistory->total() ? 'No sale lines on this page.' : 'No exact matching retail sale found.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($saleHistory->hasPages())<nav class="actions" aria-label="Device sale history pages">
            @if($saleHistory->previousPageUrl())<a class="btn soft" href="{{ $saleHistory->previousPageUrl() }}">Newer sales</a>@endif
            @if($saleHistory->nextPageUrl())<a class="btn soft" href="{{ $saleHistory->nextPageUrl() }}">Older sales</a>@endif
        </nav>@endif
        @if($saleHistory->total())<p class="tiny">No retail warranty terms were recorded with these sale lines.</p>@endif
    @else
        <p>No retail sale history is linked without a recorded IMEI or serial.</p>
    @endif
</div>

<div class="card" id="device-repairs">
    <h2>Repair history and recorded warranty policy</h2>
    <p class="sub">The warranty duration below is the saved repair-ticket setting. No warranty expiry or eligibility is inferred.</p>
    @if(trim((string)$device->imei_serial))
        <p class="tiny">{{ $history->total() }} {{ $history->total()===1 ? 'repair' : 'repairs' }}</p>
        <div class="table-wrap"><table>
            <thead><tr><th>Repair</th><th>Fault</th><th>Status</th><th>Recorded warranty</th><th>Date</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($history as $r)
                <tr><td>RA-R{{ $r->id }}</td><td>{{ $r->fault }}</td><td>{{ ucfirst(str_replace('_',' ',$r->status)) }}</td>
                    <td>{{ $r->warranty_days }} days</td><td>{{ $r->created_at }}</td><td><a href="{{ route('ra.w91.repair_review.index') }}?repair_id={{ $r->id }}">Review repair</a>
                    @if($warrantyHistoryAvailable)<div><a href="{{ route('ra.warranty.claim.show',$r->id) }}">Warranty records</a></div>@endif</td></tr>
            @empty
                <tr><td colspan="6">{{ $history->total() ? 'No repairs on this page.' : 'No exact matching repair found.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($history->hasPages())<nav class="actions" aria-label="Device repair history pages">
            @if($history->previousPageUrl())<a class="btn soft" href="{{ $history->previousPageUrl() }}">Newer repairs</a>@endif
            @if($history->nextPageUrl())<a class="btn soft" href="{{ $history->nextPageUrl() }}">Older repairs</a>@endif
        </nav>@endif
    @else
        <p>No repair history is linked without a recorded IMEI or serial.</p>
    @endif
</div>

<div class="card" id="device-warranty">
    <h2>Recorded warranty claims</h2>
    @if(!$warrantyHistoryAvailable)
        <p>Warranty claim records are not available in this installation.</p>
    @elseif(!trim((string)$device->imei_serial))
        <p>No warranty claim history is linked without a recorded IMEI or serial.</p>
    @else
        <p class="tiny">{{ $warrantyClaims->total() }} {{ $warrantyClaims->total()===1 ? 'claim' : 'claims' }} linked to exact matching repairs.</p>
        <div class="table-wrap"><table>
            <thead><tr><th>Claim / repair</th><th>Reported issue</th><th>Status</th><th>Review evidence</th><th>Recorded at</th></tr></thead>
            <tbody>
            @forelse($warrantyClaims as $claim)
                <tr><td><a href="{{ route('ra.warranty.claim.show',$claim->ra_repair_id) }}">{{ $claim->reference }}</a><div class="tiny">RA-R{{ $claim->ra_repair_id }}</div></td>
                    <td>{{ $claim->issue }}</td><td>{{ $claim->status==='approved' ? 'Approved in principle' : ucfirst(str_replace('_',' ',$claim->status)) }}</td>
                    <td><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $claim->staff_notes ?: 'No review evidence recorded.' }}</div>
                        @if($claim->reviewed_at)<div class="tiny">Reviewed {{ $claim->reviewed_at }}</div>@endif</td>
                    <td>{{ $claim->created_at }}</td></tr>
            @empty
                <tr><td colspan="5">{{ $warrantyClaims->total() ? 'No claims on this page.' : 'No warranty claims recorded for exact matching repairs.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($warrantyClaims->hasPages())<nav class="actions" aria-label="Device warranty history pages">
            @if($warrantyClaims->previousPageUrl())<a class="btn soft" href="{{ $warrantyClaims->previousPageUrl() }}">Newer claims</a>@endif
            @if($warrantyClaims->nextPageUrl())<a class="btn soft" href="{{ $warrantyClaims->nextPageUrl() }}">Older claims</a>@endif
        </nav>@endif
    @endif
</div>
@endsection
