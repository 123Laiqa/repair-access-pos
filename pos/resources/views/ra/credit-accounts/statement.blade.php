<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Statement — {{ $customer->name }}</title>
<style>body{font:14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#111;max-width:820px;margin:24px auto;padding:0 16px}h1{font-size:22px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border-bottom:1px solid #ddd;padding:6px 8px;text-align:left}td.n,th.n{text-align:right}.head{display:flex;justify-content:space-between;gap:24px}.tot{margin-top:16px;display:flex;gap:24px;flex-wrap:wrap}.tot div{border:1px solid #ddd;border-radius:8px;padding:8px 12px}.no-print{margin-bottom:16px}@media print{.no-print{display:none}body{margin:0}}</style></head>
<body>
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="no-print"><button onclick="window.print()">Print</button></div>
<div class="head"><div><h1>Statement of account</h1><div>{{ $shop->name ?? '' }}</div></div><div><strong>{{ $customer->name }}</strong><div>{{ $customer->email }}</div><div>{{ $customer->phone }}</div><div>Date: {{ now()->format('j M Y') }}</div><div>Terms: {{ $account->terms_days }} days</div></div></div>
<table><thead><tr><th>Date</th><th>Item</th><th>Reference</th><th>Due</th><th class="n">Charges</th><th class="n">Payments &amp; credits</th><th class="n">Balance</th></tr></thead><tbody>
@forelse($lines as $l)
<tr><td>{{ \Carbon\Carbon::parse($l['date'])->format('j M Y') }}</td><td>{{ $l['type'] }}</td><td>{{ $l['ref'] }}</td><td>{{ $l['due_on'] ? \Carbon\Carbon::parse($l['due_on'])->format('j M Y') : '' }}</td><td class="n">{{ $l['debit'] ? $m($l['debit']) : '' }}</td><td class="n">{{ $l['credit'] ? $m($l['credit']) : '' }}</td><td class="n">{{ $m($l['balance']) }}</td></tr>
@empty<tr><td colspan="7">No activity.</td></tr>@endforelse
</tbody></table>
<div class="tot"><div>Amount owed<br><strong>{{ $m($position['owed_pence']) }}</strong></div><div>Overdue<br><strong>{{ $m($position['overdue_pence']) }}</strong></div>
<div>Current<br>{{ $m($position['ageing']['current']) }}</div><div>1–30 days late<br>{{ $m($position['ageing']['1_30']) }}</div><div>31–60 days late<br>{{ $m($position['ageing']['31_60']) }}</div><div>Over 60 days late<br>{{ $m($position['ageing']['60_plus']) }}</div></div>
</body></html>
