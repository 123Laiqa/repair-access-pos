{{-- Repair Access POS email template
     Template: Invoice or statement (invoice_statement)   Design: Modern
     Subject: Your statement for {{ $statement_period }}
     Colours: $brand_color (shop pick for this email), $brand_on_color (text on it), $brand_ink (brand text on white), $brand_soft (light tint).
     Logo: $shop_logo_url pre-sized by POS into a 200x56 box, given as $logo_width / $logo_height.
--}}
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>Your statement for {{ $statement_period }}</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><style>td,th,p,a,span{font-family:Arial,Helvetica,sans-serif !important;}</style><![endif]-->
<style>
  body{margin:0;padding:0;width:100% !important;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}
  table{border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt;}
  img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}
  a{word-break:break-word;}
  @media only screen and (max-width:620px){
    .ra-container{width:100% !important;}
    .ra-pad{padding-left:20px !important;padding-right:20px !important;}
    .ra-h1{font-size:26px !important;line-height:32px !important;}
    .ra-img{width:100% !important;height:auto !important;}
  }
</style>
</head>
<body style="margin:0;padding:0;background:#F4F4F5;">
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:transparent;">Your account statement is ready. &#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" bgcolor="#F4F4F5" style="background:#F4F4F5;"><tr><td align="center" style="padding:36px 12px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" class="ra-container" align="center" bgcolor="#ffffff" style="width:600px;max-width:600px;margin:0 auto;text-align:left;background:#ffffff;border-radius:20px;">
<tr><td height="6" bgcolor="{{ $brand_color }}" style="height:6px;line-height:6px;font-size:6px;background:{{ $brand_color }};border-radius:20px 20px 0 0;">&nbsp;</td></tr>
<tr><td class="ra-pad" align="left" style="padding:24px 32px 18px 32px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
@if(!empty($shop_logo_url))
<td valign="middle" style="padding-right:12px;"><img src="{{ $shop_logo_url }}" width="{{ $logo_width }}" height="{{ $logo_height }}" alt="{{ $shop_name }}" style="display:block;border:0;outline:none;text-decoration:none;width:{{ $logo_width }}px;height:{{ $logo_height }}px;"></td>
@endif
@if(empty($shop_logo_url) || !empty($show_shop_name_with_logo))
<td valign="middle" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:20px;line-height:26px;font-weight:bold;color:#18181B;word-break:break-word;">{{ $shop_name }}@if(!empty($shop_tagline))<br><span style="font-size:13px;line-height:18px;font-weight:normal;color:#71717A;">{{ $shop_tagline }}</span>@endif</td>
@endif
</tr></table>
</td></tr>
<tr><td class="ra-pad" align="left" style="padding:0 32px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"><tr><td bgcolor="{{ $brand_soft }}" style="background:{{ $brand_soft }};border-radius:16px;padding:28px 28px 22px 28px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px 0;"><tr><td bgcolor="#ffffff" style="background:#ffffff;border-radius:999px;padding:6px 14px;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:18px;font-weight:bold;color:#374151;"><span style="color:#374151;">&#9679;</span>&nbsp; Statement</td></tr></table>
<h1 class="ra-h1" style="margin:0 0 10px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:30px;line-height:37px;font-weight:bold;color:#18181B;">Your statement for {{ $statement_period }}</h1>
<p style="margin:0 0 14px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:16px;line-height:25px;color:#3F3F46;font-size:17px;line-height:26px;margin:0 0 6px 0;">Here's a summary of your account.</p>
</td></tr></table>
</td></tr>
<tr><td class="ra-pad" align="left" style="padding:26px 32px 20px 32px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 24px 0;">
@if(!empty($trade_account_number))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">Account number</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $trade_account_number }}</span></td></tr>
@endif
@if(!empty($statement_date))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">Statement date</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $statement_date }}</span></td></tr>
@endif
@if(!empty($opening_balance))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">Opening balance</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $opening_balance }}</span></td></tr>
@endif
@if(!empty($payments_received))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">Payments received</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $payments_received }}</span></td></tr>
@endif
@if(!empty($new_invoices))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">New invoices</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $new_invoices }}</span></td></tr>
@endif
@if(!empty($statement_balance))
<tr><td style="padding:12px 0;border-bottom:1px solid #E4E4E7;font-family:'Segoe UI',Helvetica,Arial,sans-serif;"><span style="display:block;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;">Balance due</span><span style="display:block;font-size:17px;line-height:24px;font-weight:bold;color:#18181B;">{{ $statement_balance }}</span></td></tr>
@endif
</table>
@if(!empty($items))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 22px 0;">
<tr><td style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;padding:0 0 8px 0;border-bottom:1px solid #E4E4E7;">Item</td><td align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:12px;line-height:16px;text-transform:uppercase;letter-spacing:1px;color:#71717A;padding:0 0 8px 0;border-bottom:1px solid #E4E4E7;text-align:right;">Total</td></tr>
@foreach($items as $item)
<tr><td valign="top" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:21px;color:#18181B;padding:10px 0;border-bottom:1px solid #E4E4E7;padding-right:12px;">{{ $item['name'] }}@if(!empty($item['meta']))<br><span style="font-size:13px;color:#71717A;">{{ $item['meta'] }}</span>@endif</td><td valign="top" align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:21px;color:#18181B;padding:10px 0;border-bottom:1px solid #E4E4E7;text-align:right;white-space:nowrap;">{{ $item['total'] }}</td></tr>
@endforeach
@if(!empty($totals))
@foreach($totals as $total)
@if($loop->last)
<tr><td align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:17px;line-height:24px;color:#18181B;font-weight:bold;padding:8px 0 0 0;text-align:right;padding-right:16px;">{{ $total['label'] }}</td><td align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:17px;line-height:24px;color:#18181B;font-weight:bold;padding:8px 0 0 0;text-align:right;white-space:nowrap;">{{ $total['value'] }}</td></tr>
@else
<tr><td align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:21px;color:#3F3F46;padding:6px 0 0 0;text-align:right;padding-right:16px;">{{ $total['label'] }}</td><td align="right" style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:21px;color:#3F3F46;padding:6px 0 0 0;text-align:right;white-space:nowrap;">{{ $total['value'] }}</td></tr>
@endif
@endforeach
@endif
</table>
@endif
@if(!empty($statement_url))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 22px 0;"><tr><td align="center" bgcolor="{{ $brand_color }}" style="background:{{ $brand_color }};border-radius:999px;"><a href="{{ $statement_url }}" target="_blank" style="display:inline-block;padding:15px 34px;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:16px;line-height:20px;font-weight:bold;color:{{ $brand_on_color }};text-decoration:none;border-radius:999px;">View statement &rarr;</a></td></tr></table>
@endif
</td></tr>
<tr><td class="ra-pad" align="left" bgcolor="#18181B" style="background:#18181B;border-radius:0 0 20px 20px;padding:26px 32px;">
<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;font-weight:bold;">{{ $shop_name }}</p>
@if(!empty($shop_address))<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;">{{ $shop_address }}</p>@endif
@if(!empty($shop_phones))<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;">@foreach($shop_phones as $phone)<span style="white-space:nowrap;">@if(!empty($phone['label'])){{ $phone['label'] }}: @endif<a href="tel:{{ $phone['tel'] }}" style="color:#E4E4E7;text-decoration:none;">{{ $phone['number'] }}</a></span>@if(!$loop->last) &nbsp;&bull;&nbsp; @endif @endforeach</p>@endif
@if(!empty($shop_email) || !empty($shop_website))<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;">@if(!empty($shop_email))<a href="mailto:{{ $shop_email }}" style="color:#E4E4E7;text-decoration:none;">{{ $shop_email }}</a>@endif
@if(!empty($shop_email) && !empty($shop_website)) &nbsp;&bull;&nbsp; @endif
@if(!empty($shop_website))<a href="{{ $shop_website_url }}" target="_blank" style="color:#E4E4E7;text-decoration:none;">{{ $shop_website }}</a>@endif</p>@endif
@if(!empty($footer_note))<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;">{{ $footer_note }}</p>@endif
<p style="margin:0 0 6px 0;font-family:'Segoe UI',Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#A1A1AA;text-align:left;margin:10px 0 0 0;font-size:12px;">Powered by Repair Access POS</p>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
