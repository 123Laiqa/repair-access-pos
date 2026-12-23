@extends('ra.layout')
@section('title','Expenses')
@section('topbar','Expenses')
@section('content')
@include('ra.reports._style')
@php($m = fn ($p) => \App\Services\Reports\RaShopReports::show((int) $p, 'money'))
@php($X = \App\Services\Reports\RaExpenses::class)
<div class="pagehead"><div><div class="eyebrow">Money</div><h1>Expenses</h1><p class="sub">Keep a note of what the shop spends. Nothing is paid from here.</p></div>
@if($owner && \App\Services\Reports\RaShopReports::enabled((int) auth()->user()->ra_shop_id))<a class="btn soft" href="{{ route('ra.reports.view', 'profit') }}">Profit and loss</a>@endif</div>
<div class="card" id="add"><h2>{{ $picked ? 'Turn a till cash out into an expense' : 'Add an expense' }}</h2>
@if($picked)<p>{{ $m(abs($picked->amount_pence)) }} taken from the till at {{ $picked->branch }} on {{ \App\Services\RaStaffHours::local($picked->created_at)->format('j M, H:i') }}: {{ $picked->reason }}. <a href="{{ route('ra.expenses') }}">Not this one</a></p>@endif
<form method="POST" action="{{ route('ra.expenses.add') }}" class="form-grid">@csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
@if($picked)<input type="hidden" name="cash_entry_id" value="{{ $picked->id }}">@endif
<div class="field"><label for="e-to">Paid to</label><input id="e-to" name="paid_to" maxlength="120" required value="{{ old('paid_to') }}"></div>
<div class="field"><label for="e-c">Category</label><select id="e-c" name="category_id" required><option value="">Choose a category</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id') === (int) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
@unless($picked)
<div class="field"><label for="e-t">Amount paid (£)</label><input id="e-t" name="total" inputmode="decimal" required value="{{ old('total') }}"></div>
<div class="field"><label for="e-d">Date</label><input id="e-d" type="date" name="spent_on" required value="{{ old('spent_on', now('Europe/London')->toDateString()) }}"></div>
<div class="field"><label for="e-m">Paid by</label><select id="e-m" name="method">@foreach($X::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $v }}</option>@endforeach</select></div>
@if($owner || count($branches) > 1)<div class="field"><label for="e-b">For</label><select id="e-b" name="branch_id">@if($owner)<option value="">The whole shop</option>@endif @foreach($branches as $id => $b)<option value="{{ $id }}" @selected((int) old('branch_id') === $id)>{{ $b }}</option>@endforeach</select></div>@else<input type="hidden" name="branch_id" value="{{ array_key_first($branches) }}">@endif
@endunless
<div class="field"><label for="e-v">VAT you can claim back (£, optional)</label><input id="e-v" name="vat" inputmode="decimal" value="{{ old('vat') }}"></div>
<div class="field"><label for="e-r">Invoice or receipt number (optional)</label><input id="e-r" name="reference" maxlength="80" value="{{ old('reference') }}"></div>
<div class="field"><label for="e-n">Note (optional)</label><input id="e-n" name="note" maxlength="300" value="{{ old('note') }}"></div>
<div class="field"><label>&nbsp;</label><button class="btn">Save expense</button></div></form></div>
@if($outs->isNotEmpty() && !$picked)<details class="card"><summary>Cash taken from the till, not yet an expense ({{ $outs->count() }})</summary><div class="table-wrap" style="margin-top:12px"><table><thead><tr><th>When</th><th>Branch</th><th>Reason</th><th class="rp-num">Amount</th><th></th></tr></thead><tbody>
@foreach($outs as $o)<tr><td>{{ \App\Services\RaStaffHours::local($o->created_at)->format('j M, H:i') }}</td><td>{{ $o->branch }}</td><td>{{ $o->reason }}</td><td class="rp-num">{{ $m(abs($o->amount_pence)) }}</td><td><a class="btn soft small" href="{{ route('ra.expenses', ['cash' => $o->id]) }}#add">Make an expense</a></td></tr>@endforeach</tbody></table></div></details>@endif
<div class="card"><h2>Recorded</h2>@include('ra.reports._dates', ['route' => 'ra.expenses', 'params' => ['category' => $category]])
<form method="GET" class="rp-filter"><div class="field"><label for="f-a">From</label><input id="f-a" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="f-z">To</label><input id="f-z" type="date" name="to" value="{{ $to }}"></div>
<div class="field"><label for="f-c">Category</label><select id="f-c" name="category"><option value="">All</option>@foreach($all as $c)<option value="{{ $c->id }}" @selected($category === (int) $c->id)>{{ $c->name }}</option>@endforeach</select></div><button class="btn soft">Show</button></form>
<p><strong>Total: {{ $m($total) }}</strong></p>
<div class="table-wrap"><table><thead><tr><th>Date</th><th>Paid to</th><th>Category</th><th>For</th><th class="rp-num">Amount</th><th class="rp-num">VAT</th><th>Paid by</th><th>Added by</th><th></th></tr></thead><tbody>
@forelse($rows as $e)<tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($e->spent_on)->format('j M Y') }}</td><td>{{ $e->paid_to }}@if($e->note || $e->reference)<br><span class="tiny">{{ implode('. ', array_filter([$e->reference, $e->note])) }}</span>@endif</td><td>{{ $e->category }}</td><td>{{ $e->branch ?? 'Whole shop' }}</td><td class="rp-num">{{ $m($e->total_pence) }}</td><td class="rp-num">{{ $m($e->vat_pence) }}</td><td>{{ $e->ra_cash_entry_id ? 'Cash from the till' : ($X::METHODS[$e->method] ?? $e->method) }}</td><td>{{ $e->person }}</td>
<td><form method="POST" action="{{ route('ra.expenses.remove', $e->id) }}" onsubmit="return confirm('Remove this expense?')">@csrf @method('DELETE')<button class="btn soft small" aria-label="Remove {{ $e->paid_to }}">Remove</button></form></td></tr>
@empty<tr><td colspan="9" class="empty">No expenses for these dates.</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}</div>
@if($owner)<details class="card" id="categories"><summary>Categories</summary>
<div class="table-wrap" style="margin-top:12px"><table><tbody>@foreach($all as $c)<tr><td><form method="POST" action="{{ route('ra.expenses.category', $c->id) }}" class="rp-filter">@csrf<div class="field"><label for="c-{{ $c->id }}" class="tiny">Name</label><input id="c-{{ $c->id }}" name="name" maxlength="60" required value="{{ $c->name }}"></div><label style="display:flex;gap:7px;align-items:center;min-height:42px"><input type="checkbox" name="active" value="1" @checked($c->active)> In use</label><button class="btn soft small">Save</button></form></td></tr>@endforeach</tbody></table></div>
<form method="POST" action="{{ route('ra.expenses.category') }}" class="rp-filter" style="margin-top:12px">@csrf<div class="field"><label for="c-new">New category</label><input id="c-new" name="name" maxlength="60" required></div><button class="btn">Add category</button></form></details>@endif
@endsection
