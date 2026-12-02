<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $headline }} · {{ $shopName }}</title>
</head>
<body style="margin:0;background:#eff4f6;color:#172d38;font:16px/1.55 Arial,Helvetica,sans-serif;">
    <div style="max-width:600px;margin:0 auto;background:#fff;">
        <div style="padding:20px 24px;background:#143d4b;color:#fff;font-size:20px;font-weight:bold;">{{ $shopName }}</div>
        <div style="padding:24px;">
            <h1 style="margin:0 0 8px;font-size:26px;line-height:1.2;">{{ $headline }}</h1>
            <p style="margin:0 0 22px;">Reference <strong>{{ $reference }}</strong></p>
            @if ($items)
                <h2 style="font-size:18px;">Items for collection</h2>
                <ul style="padding-left:24px;">
                    @foreach ($items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @endif
            <table aria-label="Request details" style="width:100%;border-collapse:collapse;text-align:left;">
                @foreach ($summary as $label => $value)
                    <tr>
                        <th scope="row" style="padding:8px 10px 8px 0;vertical-align:top;border-bottom:1px solid #d4dfe3;">{{ $label }}</th>
                        <td style="padding:8px 0;vertical-align:top;border-bottom:1px solid #d4dfe3;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
            @if(($shopMessage ?? '') !== '')
                <p style="margin:20px 0;white-space:pre-line;">{{ $shopMessage }}</p>
            @endif
            <p style="margin:20px 0;">{{ $next }}</p>
            @if ($statusPage !== null)
                <p style="margin:20px 0 8px;"><a href="{{ $statusPage }}" style="background:#143d4b;color:#fff;display:inline-block;padding:10px 16px;font-weight:bold;text-decoration:underline;">Check request status</a></p>
                <p style="margin:0;">Enter your reference and the email address you used for this request.</p>
            @endif
            <h2 style="font-size:18px;margin:20px 0 4px;">Your shop</h2>
            <p style="margin:0;">{{ $address }}</p>
            @if ($phone)
                <p style="margin:4px 0;">Branch phone {{ $phone }}</p>
            @endif
            <p>Please quote <strong>{{ $reference }}</strong> when contacting the shop.</p>
        </div>
        <div style="padding:14px 24px;background:#e2edf0;color:#294951;font-size:14px;">Sent by Repair Access for {{ $shopName }}.</div>
    </div>
</body>
</html>
