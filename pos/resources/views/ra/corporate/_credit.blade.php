@php $m = fn ($v) => \App\Services\RaCorporateCredit::money((int) $v); @endphp
<div class="card" id="credit">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
    <div><h2 style="margin-bottom:4px">Account credit</h2>
      <p class="muted" style="margin:0">Off by default. When on, invoices fall due after the selected terms. Record only: nothing here takes payments or posts to accounts.</p></div>
    @if($credit['enabled'])
      @if($credit['blocked'])<span class="pill rejected">Override needed</span>@else<span class="pill approved">In terms</span>@endif
    @else<span class="pill">No credit</span>@endif
  </div>
  <div class="grid credit-stats" style="margin-top:14px;grid-template-columns:repeat(3,minmax(0,1fr))">
    <div class="stat"><div class="muted">Owed</div><strong>{{ $m($credit['outstanding']) }}</strong></div>
    <div class="stat"><div class="muted">Overdue</div><strong @if($credit['overdue']>0) style="color:#b42318" @endif>{{ $m($credit['overdue']) }}</strong>@if($credit['overdue_count'])<div class="muted">{{ $credit['overdue_count'] }} invoice{{ $credit['overdue_count']===1?'':'s' }}</div>@endif</div>
    <div class="stat"><div class="muted">Credit limit</div><strong>{{ $credit['limit']===null ? 'No limit' : $m($credit['limit']) }}</strong>@if($credit['over_limit'])<div style="color:#b42318">Over limit</div>@endif</div>
  </div>
  @if($creditBlock)<div class="notice error" style="margin-top:12px">This account {{ $creditBlock }}. New intake batches need an owner or manager override reason.</div>@endif
  <form method="POST" action="{{ route('ra.corporate.credit.save',$account->id) }}" class="form-grid" style="margin-top:12px;align-items:end">@csrf
    <div><label style="display:flex;gap:8px;align-items:center"><input type="hidden" name="credit_enabled" value="0"><input type="checkbox" name="credit_enabled" value="1" style="width:auto" @checked($credit['enabled'])> Allow credit for this client</label></div>
    <div><label>Payment terms</label><select name="credit_terms_days">@foreach(\App\Services\RaCorporateCredit::TERMS as $t)<option value="{{ $t }}" @selected($credit['terms']===$t)>{{ $t }} days</option>@endforeach</select></div>
    <div><label>Credit limit (GBP, optional)</label><input name="credit_limit" type="number" min="0" step="0.01" max="9999999" value="{{ $credit['limit']===null ? '' : number_format($credit['limit']/100,2,'.','') }}" placeholder="No limit"></div>
    <div><button class="btn">Save credit settings</button></div>
  </form>
  <h3 style="margin-top:18px">Prepared invoices</h3>
  <div class="table-wrap"><table class="credit-lines"><thead><tr><th>Invoice</th><th>Batch</th><th>Amount</th><th>Due</th><th>Status</th><th>Payment</th></tr></thead><tbody>
  @forelse($credit['invoices'] as $inv)
    <tr><td>{{ $inv['reference'] }}@if($inv['customer_reference'])<div class="muted">{{ $inv['customer_reference'] }}</div>@endif</td>
      <td><a href="{{ route('ra.corporate.batch',$inv['batch_id']) }}">#{{ $inv['batch_id'] }}</a></td>
      <td>{{ $m($inv['gross_minor']) }}</td><td>{{ \Carbon\Carbon::parse($inv['due_on'])->format('j M Y') }}</td>
      <td>@if($inv['state']==='paid')<span class="pill approved">Paid</span>@elseif($inv['state']==='overdue')<span class="pill rejected">Overdue</span>@else<span class="pill">Open</span>@endif</td>
      <td>@if($inv['paid_on']){{ \Carbon\Carbon::parse($inv['paid_on'])->format('j M Y') }}@if($inv['paid_reference']) · {{ $inv['paid_reference'] }}@endif
        @else<form method="POST" action="{{ route('ra.corporate.credit.payment',$account->id) }}" style="display:flex;gap:6px;flex-wrap:wrap;margin:0">@csrf<input type="hidden" name="preparation_id" value="{{ $inv['id'] }}"><input type="date" name="paid_on" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required style="width:auto"><input name="reference" maxlength="120" placeholder="Reference" style="width:120px"><button class="btn light">Record payment</button></form>@endif</td></tr>
  @empty<tr><td colspan="6">No prepared invoices for this account yet.</td></tr>@endforelse
  </tbody></table></div>
  <h3 style="margin-top:18px">Completed, not yet invoiced <span class="muted" style="font-weight:400;font-size:13px">(for information, never blocks a booking)</span></h3>
  @if($credit['unbilled'])
  <p class="muted" style="margin:4px 0 8px">{{ count($credit['unbilled']) }} closed batch{{ count($credit['unbilled'])===1?'':'es' }} · {{ $m($credit['unbilled_minor']) }} in billing drafts @if($credit['unbilled_unpriced']) · {{ $credit['unbilled_unpriced'] }} not priced yet @endif</p>
  <div class="table-wrap"><table class="credit-lines"><thead><tr><th>Batch</th><th>Closed</th><th>Draft amount</th></tr></thead><tbody>
  @foreach($credit['unbilled'] as $u)
    <tr><td><a href="{{ route('ra.corporate.batch',$u['batch_id']) }}">#{{ $u['batch_id'] }}</a>@if($u['reference']) <span class="muted">{{ $u['reference'] }}</span>@endif</td>
      <td>{{ \Carbon\Carbon::parse($u['closed_on'])->format('j M Y') }}</td>
      <td>@if($u['gross_minor']===null)<span class="muted">Not priced yet</span>@else{{ $m($u['gross_minor']) }} <span class="muted">incl. VAT, draft</span>@endif</td></tr>
  @endforeach
  </tbody></table></div>
  @else<p class="muted" style="margin:4px 0 0">No completed work waiting for an invoice.</p>@endif
</div>
<style>@media (max-width:610px){.grid.credit-stats{grid-template-columns:1fr!important}}@media (max-width:700px){table.credit-lines{min-width:0}table.credit-lines thead{display:none}table.credit-lines tr{display:block;border-bottom:1px solid #e5e7eb;padding:8px 0}table.credit-lines td{display:block;border:0;padding:3px 0}}</style>
