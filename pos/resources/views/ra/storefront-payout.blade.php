<!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Pay the customer</title>
<style>body{margin:0;background:#f4f6f8;color:#17221a;font:16px/1.5 Arial,Helvetica,sans-serif}main{max-width:460px;margin:32px auto;padding:24px;background:#fff;border:1px solid #dfe4e8;border-radius:14px}h1{font-size:22px;margin:0 0 4px}dl{margin:18px 0}dt{color:#5a6670;font-size:13px}dd{margin:0 0 14px;font-size:20px;font-weight:700;overflow-wrap:anywhere}p{margin:0 0 10px}</style></head>
<body><main data-no-eva>
<h1>Pay the customer by bank transfer</h1><p>{{ $row->reference }}</p>
<dl><dt>Amount</dt><dd>£{{ number_format($pence/100,2) }}</dd>
<dt>Name on account</dt><dd>{{ $bank['name'] }}</dd>
<dt>Sort code</dt><dd>{{ implode('-',str_split($bank['sort'],2)) }}</dd>
<dt>Account number</dt><dd>{{ $bank['account'] }}</dd></dl>
<p>Send this from your own bank. This system does not send money.</p>
<p>Then close this tab, enter the transfer reference on the website request and post the exchange. These details are deleted then.</p>
</main></body></html>
