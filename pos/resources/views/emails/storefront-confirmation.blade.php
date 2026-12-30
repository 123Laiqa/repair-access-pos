<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">
    
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $headline }} · {{ $shopName }}</title>
</head>
@php
    $kindLabel = ['repair' => 'Booking confirmation of your', 'sell' => 'Trade-in request for your', 'buy' => 'Collection order for your'][$kind ?? 'buy'] ?? 'Confirmation of your';
    if ($delivery ?? false) $kindLabel='Delivery order for your';
    if ($paidRepairRequest ?? false) $kindLabel='Payment received for your repair request';
    $greeting = trim((string) ($firstName ?? '')) !== '' ? 'Hi '.$firstName.',' : 'Hello,';
@endphp
<body style="margin:0;padding:0;background:#ececec;color:#1d1630;font:15px/1.55 Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ececec;"><tr><td align="center" style="padding:24px 8px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;">
    <tr><td style="padding:26px 36px;font-size:22px;font-weight:bold;color:#1d1630;">{{ $shopName }}</td></tr>

    <tr><td style="background:#eef4fc;padding:36px;">
        <div style="font-size:26px;line-height:1.3;font-weight:bold;color:#1d1630;">{{ $kindLabel }}</div>
        <div style="font-size:26px;line-height:1.3;font-weight:bold;color:#d81b7a;margin:4px 0 18px;">{{ $title ?? $headline }}</div>
        <div style="font-size:17px;font-weight:bold;margin:0 0 22px;">Your reference: {{ $reference }}</div>
        <p style="margin:0 0 12px;">{{ $greeting }}</p>
        <p style="margin:0 0 16px;">Thanks for choosing {{ $shopName }}! {{ ($paidRepairRequest ?? false) ? 'The shop will confirm the arrangements separately.' : (($kind ?? '') === 'buy' ? 'Your order details are below.' : 'Your appointment details are as follows:') }}</p>
        <p style="margin:0 0 16px;font-weight:bold;line-height:1.6;">
            @if(!empty($visitText)){{ $visitText }}<br>@endif
            @if($phone){{ $phone }}<br>@endif
            {{ $address }}
        </p>
        @if($paidRepairRequest ?? false)
            <p style="margin:0 0 16px;">Please back up your device before the repair.</p>
        @elseif(($kind ?? '') === 'repair')
            <p style="margin:0 0 16px;color:#d81b7a;">Please try to arrive 5–10 minutes before your appointment. Before bringing in your device, we advise backing it up to avoid losing any data.</p>
        @elseif(($kind ?? '') === 'sell')
            <p style="margin:0 0 16px;color:#d81b7a;">Please bring photo ID and remove any passcode, Apple ID or Google account lock. The final offer is confirmed after we inspect your device.</p>
        @elseif($delivery ?? false)
            <p>{{ $next ?? 'The shop will contact you to arrange payment before dispatch.' }}</p>
        @else
            <p style="margin:0 0 16px;color:#d81b7a;">{{ $next ?? 'Please wait for the shop to confirm your order is ready before collecting it.' }}</p>
        @endif
        @if(($shopMessage ?? '') !== '')<p style="margin:0 0 16px;white-space:pre-line;">{{ $shopMessage }}</p>@endif
        @if(!($paidRepairRequest ?? false))
            <p style="margin:0;">We look forward to seeing you soon!</p>
        @endif
    </td></tr>

    <tr><td style="background:#fde8f3;padding:36px;">
        <div style="font-size:24px;margin:0 0 16px;color:#1d1630;">Your order details:</div>
        @if ($items)
            <p style="margin:0 0 4px;font-weight:bold;">Items</p>
            @foreach ($items as $item)
                <p style="margin:0;color:#d81b7a;font-weight:bold;">- {{ $item }}</p>
            @endforeach
            <p style="margin:0 0 12px;"></p>
        @endif
        @foreach ($summary as $label => $value)
            <p style="margin:0;font-weight:bold;">{{ $label }}:</p>
            <p style="margin:0 0 10px;color:#d81b7a;font-weight:bold;">{{ $value }}</p>
        @endforeach
        <p style="margin:16px 0 0;">{{ $next }}</p>
        @if ($statusPage !== null)
            <p style="margin:16px 0 0;">Check your request at any time <a href="{{ $statusPage }}" style="color:#1d1630;font-weight:bold;">here</a> using your reference and email address.</p>
        @endif
        <p style="margin:16px 0 0;">Please quote <strong>{{ $reference }}</strong> if you contact us{{ $phone ? ' on '.$phone : '' }}.</p>
    </td></tr>

    <tr><td style="padding:28px 36px;font-weight:bold;">{{ $shopName }}{{ !empty($branchName) ? ' '.$branchName : '' }}</td></tr>

    <tr><td style="background:#2a0f3a;padding:26px 20px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            @foreach (($trustPoints ?? ['Express repairs', 'Warranty included', 'Quality parts', 'Qualified experts']) as $point)
                <td align="center" style="color:#ffffff;font-size:14px;padding:4px;width:25%;">{{ $point }}</td>
            @endforeach
        </tr></table>
    </td></tr>
    <tr><td style="padding:12px 20px;font-size:12px;color:#6b6478;text-align:center;">Sent by Repair Access for {{ $shopName }}.</td></tr>
</table>
</td></tr></table>
</body>
</html>
