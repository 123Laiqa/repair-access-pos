@extends('ra.layout')
@section('title', 'Wholesale Availability Exposure')
@section('content')
<div style="max-width:1050px;margin:0 auto;padding:22px 10px 45px">
    <div style="font-size:11px;letter-spacing:1.8px;font-weight:800;color:#257aec;margin-bottom:10px">W55 / {{ $isAdmin ? 'SUPERADMIN' : 'WHOLESALE SUPPLIER' }}</div>
    <h1 style="font-size:28px;font-weight:800;color:#0b2b51;margin:0 0 12px">Reported Availability &amp; Enquiry Exposure</h1>
    <p style="color:#4a6586;margin-bottom:18px;line-height:1.65">Read-only risk indicators for <strong>supplier-reported catalogue quantity</strong> versus outstanding requested and accepted enquiries. This is NOT reserved stock, committed sales, warehouse inventory, guaranteed availability or an oversell-prevention mechanism. Already Received handovers are excluded.</p>
    <div style="background:#fff;border:1px solid #d9e5f5;border-radius:16px;padding:20px;overflow-x:auto">
        @if(count($rows) === 0)
            <p>No approved supplier listings found.</p>
        @else
        <table style="width:100%;border-collapse:collapse;text-align:left;font-size:13px;min-width:760px">
            <thead><tr style="border-bottom:1px solid #d8e3f1;color:#405c7b">
                @if($isAdmin)<th style="padding:12px 8px">Supplier</th>@endif
                <th style="padding:12px 8px">Product / SKU</th><th>Reported</th><th>Requested</th><th>Accepted*</th><th>Open total</th><th>Difference</th><th>Warning</th>
            </tr></thead>
            <tbody>
            @foreach($rows as $r)
                <tr style="border-bottom:1px solid #edf2fa">
                    @if($isAdmin)<td style="padding:12px 8px">{{ $r->supplier_name }}</td>@endif
                    <td style="padding:12px 8px"><strong>{{ $r->name }}</strong><div style="color:#627b99">{{ $r->sku }} · MOQ {{ $r->moq }}</div></td>
                    <td>{{ $r->reported_qty }}</td><td>{{ $r->requested_qty }}</td><td>{{ $r->accepted_qty }}</td><td>{{ $r->open_qty }}</td><td>{{ $r->headroom }}</td>
                    <td>
                        @if($r->level === 'out_of_stock')<strong style="color:#ad3131">Reported zero</strong>
                        @elseif($r->level === 'exceeds_reported')<strong style="color:#ad3131">Open demand exceeds report</strong>
                        @elseif($r->level === 'at_limit')<strong style="color:#a26500">At reported limit</strong>
                        @elseif($r->level === 'below_moq')<strong style="color:#a26500">Below MOQ</strong>
                        @else<span style="color:#516e90">No threshold warning</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
    <p style="color:#526b87;font-size:12px;line-height:1.65;margin-top:14px">*Accepted enquiries exclude ones with a buyer-confirmed Received handover. Requested enquiries may never become sales. The difference is a rough exposure indicator, not a free-stock balance. Data is a point-in-time snapshot and does not atomically reserve units or prevent simultaneous acceptance.</p>
    @unless($isAdmin)
        <p style="margin-top:18px"><a href="{{ route('ra.wholesale.stock.supplier') }}" style="color:#237ce4;font-weight:700">Review your supplier-reported quantities</a></p>
    @endunless
</div>
@endsection
