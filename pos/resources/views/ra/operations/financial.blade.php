@extends('ra.layout')
@section('title','Till')
@section('topbar','Till')
@section('content')
@include('ra.operations.partials.retail_nav', ['active'=>'till'])
<div id="ra-cash-page">
@php
    $raBranchNames = $financialBranches->pluck('name', 'id');
    $raCashDifferences = $sessions->where('status','closed')->filter(fn($session)=>$session->variance_pence !== null && (int)$session->variance_pence !== 0);
    $raLatestDifference = $raCashDifferences->first();
    $raCashMoney = fn($pence)=>$pence === null ? '—' : ($pence < 0 ? '−' : '').'£'.number_format(abs($pence)/100,2);
@endphp
<div class="pagehead">
  <div><div class="eyebrow">Shop counter</div><h1>Till</h1><p class="retail-intro">Open the till, record cash added or taken out, then count the cash when you close.</p></div>
  <div class="actions"><a class="btn soft" href="{{ route('ra.returns.index') }}">Returns & refunds</a></div>
</div>
<style>
#ra-financial-actions{border:1px solid #dbe5f0;border-radius:14px;padding:22px;background:#fff}
#ra-financial-actions .ra-empty-note{color:#64748b;background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:9px;font-size:13px}
#ra-financial-actions .ra-action-intro{color:#64748b;margin:5px 0 18px;font-size:13px}
#ra-financial-actions h3{font-size:15px;font-weight:700;color:#172b4d;margin:24px 0 12px;padding-top:16px;border-top:1px solid #e8edf4}
#ra-financial-actions h3:first-of-type{margin-top:10px;border-top:0;padding-top:0}
#ra-financial-actions .r17-form{border:1px solid #e3eaf2;border-radius:12px;padding:16px 18px;margin:12px 0 18px;background:#f8fafc;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px}
#ra-financial-actions .r17-form>p,#ra-financial-actions .r17-form>label:has(input[type=checkbox]){grid-column:1/-1;margin:0}
#ra-financial-actions .r17-form>label{font-size:12px;font-weight:600;color:#334155;align-self:end}
#ra-financial-actions .r17-form>input,#ra-financial-actions .r17-form>select,#ra-financial-actions .r17-form>textarea{grid-column:1/-1;width:100%;box-sizing:border-box;border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:10px 12px;min-height:39px;font-size:13px;color:#0f172a}
#ra-financial-actions .r17-form>input[type=hidden]{display:none}
#ra-financial-actions .r17-form>button{grid-column:1/-1;justify-self:start;background:#1676df;color:#fff;border:0;border-radius:8px;padding:11px 18px;font-weight:700;cursor:pointer;font-size:13px}
#ra-financial-actions .r17-form>button:disabled{opacity:.55;cursor:wait}
#ra-financial-actions .ra-action-feedback{padding:13px 15px;border-radius:9px;margin:12px 0;font-weight:600;font-size:13px}
#ra-financial-actions .ra-good{background:#edf9f2;color:#166534;border:1px solid #b9e5c9}
#ra-financial-actions .ra-bad{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}
#ra-financial-actions #ra-reconciliation-result{margin:14px 0;padding:16px;background:#f8fafc;border:1px solid #dbe5f0;border-radius:10px}
#ra-financial-actions .ra-reconcile-table{width:100%;border-collapse:collapse}
#ra-financial-actions .ra-reconcile-table th,#ra-financial-actions .ra-reconcile-table td{padding:10px;border-bottom:1px solid #e2e8f0;text-align:left}
#ra-financial-actions .ra-reconcile-table td{text-align:right;font-weight:700}
@media(max-width:650px){#ra-financial-actions{padding:14px}#ra-financial-actions .r17-form{grid-template-columns:1fr;padding:12px}}
</style>


{{-- FINANCIAL RETURN FORM R2 --}}
@if(session('financial_success'))
<div class="notice">{{ session('financial_success') }}</div>
@endif

@if($errors->any())
<div class="notice error" role="alert">
 <strong>Please correct the following:</strong>
 <ul>
 @foreach($errors->all() as $error)
 <li>{{ $error }}</li>
 @endforeach
 </ul>
</div>
@endif



{{-- RA_FINANCIAL_CASH_SEPARATION_V1 --}}
<div class="card retail-next-step">
@if($openCashSessions->isEmpty())
<h2>No till is open</h2>
<p class="retail-intro">{{ !config('ra_financial.actions_enabled',false) ? 'Till actions are locked. You can review saved reports below.' : ($financialBranches->isEmpty() ? 'No active branches are available to your account. Ask the shop owner to check your branch access.' : ($canApproveReturns ? 'Start with the cash already in the drawer. Open a till below before recording cash added or taken out.' : 'An owner or manager can open the till. You can review saved reports below.')) }}</p>
@else
<h2>{{ $openCashSessions->count() }} {{ $openCashSessions->count() === 1 ? 'till is' : 'tills are' }} open</h2>
@foreach($openCashSessions as $session)
<p><strong>{{ $raBranchNames->get($session->ra_branch_id, 'Branch #'.$session->ra_branch_id) }}</strong> · Till #{{ $session->id }} · <a href="{{ route('ra.financial.cash.report',$session->id) }}">View open summary</a></p>
@endforeach
@endif
</div>
@if($raLatestDifference)
<div class="retail-warning" role="note">
<strong>A saved till report needs review.</strong>
<p>{{ $raBranchNames->get($raLatestDifference->ra_branch_id, 'Branch #'.$raLatestDifference->ra_branch_id) }} · Till #{{ $raLatestDifference->id }} has a recorded cash difference of <strong>{{ $raCashMoney($raLatestDifference->variance_pence) }}</strong>.
<a href="{{ route('ra.financial.cash.report',$raLatestDifference->id) }}">View Z report</a>.</p>
<p class="retail-muted">{{ $raCashDifferences->count() }} {{ $raCashDifferences->count() === 1 ? 'closed till has' : 'closed tills have' }} a nonzero difference among the {{ $sessions->count() }} reports on this page. Check the saved count and activity before deciding what follow-up is needed.</p>
</div>
@endif
<div class="card" id="ra-financial-actions">
<h2>Till actions</h2>

@if(!config('ra_financial.actions_enabled',false))
<div class="retail-warning" role="note">Transaction actions are currently locked.</div>
@else
{{-- R21 CASH ROLE VISIBILITY --}}
@if($canApproveReturns)
<details class="retail-details" @if($openCashSessions->isEmpty() || $errors->any()) open @endif>
<summary>{{ $openCashSessions->isEmpty() ? 'Open a till' : 'Open another till' }}</summary>
@php
 $raOpenCashBranchIds = $openCashSessions->pluck('ra_branch_id')->map(fn($id)=>(int)$id)->all();
 $raCashAvailableBranches = $financialBranches->filter(fn($b)=>!in_array((int)$b->id,$raOpenCashBranchIds,true));
@endphp
@if(count($raOpenCashBranchIds))
<div class="ra-workflow-hint">Cash session already open for {{ count($raOpenCashBranchIds) === 1 ? 'a branch' : 'some branches' }}. Close it below before opening another session for the same branch.</div>
@endif
@if($raCashAvailableBranches->isNotEmpty())
<form class="r17-form" method="POST" action="{{ route('ra.financial.cash.open') }}" data-cash-action="open">
@csrf
<label for="raCashOpenBranch">Branch</label>
<select id="raCashOpenBranch" name="branch_id" required>
@foreach($raCashAvailableBranches as $branch)
<option value="{{ $branch->id }}">{{ $branch->name ?: 'Branch #'.$branch->id }}</option>
@endforeach
</select>
@if(\App\Services\Till\RaTillCare::enabled((int) auth()->user()->ra_shop_id) && ($raTills = \App\Services\Till\RaTillCare::tills((int) auth()->user()->ra_shop_id)->whereIn('ra_branch_id', $raCashAvailableBranches->pluck('id')))->isNotEmpty())
<label for="raTillName">Till (optional)</label>
<select id="raTillName" name="till_name_id"><option value="">Not named</option>@foreach($raTills as $raT)<option value="{{ $raT->id }}">{{ $raT->name }} ({{ $raBranchNames->get($raT->ra_branch_id, 'Branch #'.$raT->ra_branch_id) }})</option>@endforeach</select>
@endif
<label for="raCashOpeningAmount">Opening cash (£)</label>
<input id="raCashOpeningAmount" type="number" name="opening_amount" min="0" max="9999999.99" step="0.01" inputmode="decimal" placeholder="For example, 100.00" required>
@if(\App\Services\Till\RaTillCare::enabled((int) auth()->user()->ra_shop_id))@include('ra.till-care._count', ['for' => 'raCashOpeningAmount'])@endif
<button type="submit">Open till</button>
</form>
@else
@if($financialBranches->isEmpty())
<div class="ra-workflow-hint">No active branches are available to your account. Ask the shop owner to check your branch access.</div>
@else
<div class="ra-workflow-hint">All accessible branches already have an open till. Use Count and close a till below.</div>
@endif
@endif
</details>

<details class="retail-details" @if($openCashSessions->isNotEmpty() || $errors->any()) open @endif>
<summary>Add or take cash from an open till</summary>
<p class="ra-action-intro">Use this for a float top-up or an expense. Choose the correct till and give a reason.</p>
@forelse($openCashSessions as $session)
<form class="r17-form" method="POST" action="{{ route('ra.financial.cash.movements.store') }}" data-cash-action="movement"
 data-session-label="{{ $raBranchNames->get($session->ra_branch_id, 'Branch #'.$session->ra_branch_id) }} — till #{{ $session->id }}">
@csrf
<input type="hidden" name="branch_id" value="{{ $session->ra_branch_id }}">
<input type="hidden" name="cash_session_id" value="{{ $session->id }}">
<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<p><strong>{{ $raBranchNames->get($session->ra_branch_id, 'Branch #'.$session->ra_branch_id) }}</strong> — Till #{{ $session->id }}
 <a href="{{ route('ra.financial.cash.report', $session->id) }}">View open session summary</a></p>
<label for="raCashDirection{{ $session->id }}">Cash movement</label>
<select id="raCashDirection{{ $session->id }}" name="direction" required>
<option value="">Choose cash in or cash out</option>
<option value="in">Cash in — money added to this till</option>
<option value="out">Cash out — money taken from this till</option>
</select>
<label for="raCashMovementAmount{{ $session->id }}">Amount (£)</label>
<input id="raCashMovementAmount{{ $session->id }}" type="number" name="amount" min="0.01" max="9999999.99" step="0.01" inputmode="decimal" placeholder="For example, 25.50" required>
<label for="raCashMovementReason{{ $session->id }}">Reason</label>
<textarea id="raCashMovementReason{{ $session->id }}" name="reason" minlength="3" maxlength="500" rows="2" placeholder="For example, float top-up or stationery purchase" required></textarea>
<label for="raCashMovementReference{{ $session->id }}">Reference (optional)</label>
<input id="raCashMovementReference{{ $session->id }}" name="reference" maxlength="160" placeholder="Receipt or expense reference">
<button type="submit">Record cash in or out</button>
</form>
@empty
<p class="ra-empty-note">Open a cash session before recording cash in or cash out.</p>
@endforelse
</details>

<details class="retail-details" @if($errors->any()) open @endif>
<summary>Count and close a till</summary>
<p class="ra-action-intro">Count the cash in the drawer and enter the actual amount. The saved report will show any difference.</p>
@forelse($openCashSessions as $session)
<form class="r17-form" method="POST" action="{{ route('ra.financial.cash.close',$session->id) }}" data-cash-action="close">
@csrf
<p><strong>Session #{{ $session->id }}</strong> — {{ $raBranchNames->get($session->ra_branch_id, 'Branch #'.$session->ra_branch_id) }} — Opening balance £{{ number_format(((int)$session->opening_pence)/100,2) }}</p>
<label for="raCashCounted{{ $session->id }}">Counted cash (£)</label>
<input id="raCashCounted{{ $session->id }}" type="number" name="counted_amount" min="0" max="9999999.99" step="0.01" inputmode="decimal" placeholder="For example, 275.50" required>
@if(\App\Services\Till\RaTillCare::enabled((int) auth()->user()->ra_shop_id))@include('ra.till-care._count', ['for' => 'raCashCounted'.$session->id])@endif
<label for="raCashNotes{{ $session->id }}">Closing notes</label>
<input id="raCashNotes{{ $session->id }}" name="notes" maxlength="1000">
<button type="submit">Close till and save report</button>
</form>
@empty
<div class="ra-workflow-hint">No open cash sessions available to close.</div>
@endforelse
</details>

<details class="retail-details" @if($errors->any()) open @endif>
<summary>Compare sales and payments for a period</summary>
<p class="ra-action-intro">Choose a branch and dates to review sales, recorded payments and refunds. Use a till report for the cash count and manual cash movements.</p>
@if($financialBranches->isNotEmpty())
<form class="r17-form" method="GET" action="{{ route('ra.financial.reconciliation') }}">
<label for="raReconciliationBranch">Branch</label>
<select id="raReconciliationBranch" name="branch_id" required>
@foreach($financialBranches as $branch)
<option value="{{ $branch->id }}">{{ $branch->name ?: 'Branch #'.$branch->id }}</option>
@endforeach
</select>
<label for="raReconciliationFrom">From</label><input id="raReconciliationFrom" type="date" name="from" required>
<label for="raReconciliationTo">To</label><input id="raReconciliationTo" type="date" name="to" required>
<button type="submit">View sales and payments</button>
</form>
@else
<p class="ra-empty-note">Reconciliation is available when an active branch is assigned to your account.</p>
@endif
</details>
@else
<p class="ra-empty-note">You can review cash sessions, movements and reports below. A shop owner or manager can record cash movements, open or close a session and run reconciliation.</p>
@endif
@endif
<div id="ra-action-feedback" role="status" aria-live="polite" hidden></div>
<div id="ra-reconciliation-result" aria-live="polite" hidden></div>
</div>

{{-- RA_FINANCIAL_RETURNS_REMOVED_V2 --}}
<details class="retail-details" id="ra-till-history" @if(request()->has('sessions_page')) open @endif><summary>Till history &amp; Z reports ({{ $sessions->count() }} shown)</summary><p class="retail-muted">Browse all accessible sessions, newest first. A dash means the figure has not been recorded.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$sessionsPaginator,'label'=>'Till history','anchor'=>'ra-till-history'])
<div class="table-wrap"><table><thead><tr><th>Till</th><th>Branch</th><th>Status</th><th>Expected cash</th><th>Recorded difference</th><th>Report</th></tr></thead><tbody>
@php
$raTillNames = \App\Services\Till\RaTillCare::names((int) auth()->user()->ra_shop_id, $sessions->pluck('id'));
@endphp
@forelse($sessions as $item)<tr><td>#{{ $item->id }} {{ $raTillNames[$item->id] ?? '' }}</td><td>{{ $raBranchNames->get($item->ra_branch_id, 'Branch #'.$item->ra_branch_id) }}</td><td>{{ ucfirst($item->status) }}</td><td>{{ $raCashMoney($item->expected_pence) }}</td><td>{{ $raCashMoney($item->variance_pence) }}</td><td><a href="{{ route('ra.financial.cash.report', $item->id) }}">{{ $item->status === 'closed' ? 'View Z report' : 'View open summary' }}</a></td></tr>
@empty<tr><td colspan="6">No cash sessions.</td></tr>@endforelse</tbody></table></div></details>

<details class="retail-details" id="ra-cash-movement-history" @if(request()->has('movements_page')) open @endif><summary>Cash added or taken out</summary>
<p class="sub">Cash added to or taken from tills in your accessible branches. Open a session report for its sales, refunds and closing totals.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$movementsPaginator,'label'=>'Cash movements','anchor'=>'ra-cash-movement-history'])
<div class="table-wrap"><table><thead><tr><th>Recorded</th><th>Branch</th><th>Movement</th><th>Amount</th><th>Reason</th><th>Reference</th><th>Recorded by</th></tr></thead><tbody>
@forelse($recentCashMovements as $movement)
@php
 $raMovementDirection = $movement->direction ?? $movement->type ?? '';
 $raMovementOut = in_array($raMovementDirection, ['out', 'cash_out'], true);
@endphp
<tr>
<td>{{ $movement->created_at ? \Illuminate\Support\Carbon::parse($movement->created_at)->format('d M Y, H:i') : '—' }}</td>
<td>{{ $movement->branch_name }}</td>
<td>{{ $raMovementOut ? 'Cash out' : 'Cash in' }}</td>
<td>{{ $raMovementOut ? '−' : '+' }}£{{ number_format(abs((int)$movement->amount_pence)/100, 2) }}</td>
<td>{{ $movement->reason }}</td>
<td>{{ $movement->reference ?: '—' }}</td>
<td>{{ $movement->actor_name ?? '—' }}</td>
</tr>
@empty
<tr><td colspan="7">No manual cash movements recorded.</td></tr>
@endforelse
</tbody></table></div>
</details>

<details class="retail-details"><summary>Summary of the reports shown</summary>
    <p>Recorded opening and closing session overview.</p>

    @php
        $r15OpenSessions = $sessions->where('status','open');
        $r15ClosedSessions = $sessions->where('status','closed');
        $r15Variance = $r15ClosedSessions->sum('variance_pence');
    @endphp

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Sessions shown</th>
                    <th>Open</th>
                    <th>Closed</th>
                    <th>Net recorded variance</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $sessions->count() }}</td>
                    <td>{{ $r15OpenSessions->count() }}</td>
                    <td>{{ $r15ClosedSessions->count() }}</td>
                    <td>£{{ number_format($r15Variance / 100, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p>These figures cover only the selected page of till history. Positive and negative variances may offset each other.</p>
</details>

@if($canApproveReturns)
<details class="retail-details"><summary>Sale void review</summary>
<p>Review void requests and any linked returns or refunds before taking action.</p>
<a class="btn soft" href="{{ route('ra.financial.void-readiness') }}">Open Sale Void Review</a>
</details>
@endif

@if(config('ra_financial.actions_enabled',false))
<script>
(function(){
 'use strict';
 function ready(){
  const root=document.getElementById('ra-financial-actions');
  if(!root)return;
  const notice=document.getElementById('ra-action-feedback');
  const result=document.getElementById('ra-reconciliation-result');
  try{
   const saved=sessionStorage.getItem('ra-financial-feedback');
   if(saved){sessionStorage.removeItem('ra-financial-feedback');show(saved,'success');}
  }catch(e){}
  function show(message,type,report=false){notice.dataset.reportFeedback=String(report);notice.textContent=message;notice.className='ra-action-feedback '+(type==='success'?'ra-good':'ra-bad');notice.hidden=false;notice.scrollIntoView({behavior:'smooth',block:'nearest'});}
  if(!window.fetch || !window.FormData)return;
  root.querySelectorAll('form.r17-form').forEach(function(form){
   const isGet=form.getAttribute('method').toUpperCase()==='GET';
   let reportVersion=0;
   function clearReport(){
    reportVersion++;
    result.hidden=true;
    result.textContent='';
    if(notice.dataset.reportFeedback==='true')notice.hidden=true;
   }
   if(isGet){
    form.addEventListener('input',clearReport);
    form.addEventListener('change',clearReport);
   }
   form.addEventListener('submit',async function(e){
    e.preventDefault();
    if(form.dataset.submitting==='true')return;
    if(!form.reportValidity())return;
    if(isGet)clearReport();
    const submittedVersion=reportVersion;
    const isMovement=form.dataset.cashAction==='movement';
    let confirmation='Confirm this action? This will save changes to live records.';
    if(isMovement){
     const direction=form.querySelector('[name="direction"]').value==='out'?'cash out':'cash in';
     confirmation='Record £'+form.querySelector('[name="amount"]').value+' '+direction+' for '+form.dataset.sessionLabel+'?';
    }
    if(!isGet && !window.confirm(confirmation))return;
    const button=form.querySelector('button[type="submit"]');
    form.dataset.submitting='true';
    button.disabled=true;
    const oldLabel=button.textContent;
    button.textContent=isGet?'Loading…':'Saving…';
    try{
     const url=isGet?form.action+'?'+new URLSearchParams(new FormData(form)).toString():form.action;
     const options={method:isGet?'GET':'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}};
     if(!isGet)options.body=new FormData(form);
     const response=await fetch(url,options);
     if(response.status===419)throw new Error('Your session expired. Refresh the page, then try again.');
     if(response.status===401)throw new Error('Please sign in again before recording changes.');
     const contentType=response.headers.get('content-type')||'';
     if(!contentType.includes('application/json'))throw new Error(isMovement?'The server did not confirm this cash movement. Retry the same entry before starting a new one.':'Server returned an unexpected page. Please refresh and try again.');
     const data=await response.json();
     if(isGet && submittedVersion!==reportVersion)return;
     if(!response.ok){
      let errors=data.errors?Object.values(data.errors).reduce(function(a,b){return a.concat(b);},[]).join('; '):'';
      let message=data.message||'Operation failed ('+response.status+')';
      if(message==='Open session exists.')message='This branch already has an open cash session. Close the current session before opening another.';
      if(isMovement && response.status===404)message='This till is no longer available to your account. Refresh and choose an open session.';
      if(isMovement && message==='Cash session is closed.')message='This till has been closed. Refresh the page before recording another movement.';
      if(isMovement && message==='This idempotency key was already used for a different cash movement.')message='This entry was already used to record a different cash movement. Check recent movements before starting a new entry.';
      throw new Error(errors||message);
     }
     if(isGet){
      const amount=function(v){return '£'+(Number(v||0)/100).toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2});};
      const branch=form.querySelector('[name="branch_id"]');
      result.innerHTML='';
      const heading=document.createElement('h4');heading.textContent='Reconciliation — '+branch.options[branch.selectedIndex].text+' ('+form.querySelector('[name="from"]').value+' to '+form.querySelector('[name="to"]').value+')';result.appendChild(heading);
      const rows=[['Invoices issued',data.invoice_gross_pence],['Payments received',data.recorded_payments_pence],['Goods credits issued',data.credit_notes_pence],['Net goods value',data.net_goods_pence],['Credit VAT',data.credit_vat_pence],['Completed money refunds',data.completed_refunds_pence],['Net recorded receipts',data.net_recorded_receipts_pence]];
      const table=document.createElement('table');table.className='ra-reconcile-table';
      rows.forEach(function(r){const tr=document.createElement('tr');const a=document.createElement('th');a.textContent=r[0];const b=document.createElement('td');b.textContent=amount(r[1]);tr.appendChild(a);tr.appendChild(b);table.appendChild(tr);});result.appendChild(table);
      const note=document.createElement('p');note.textContent='Recorded activity only; not a bank settlement statement.';result.appendChild(note);
      result.hidden=false;show('Reconciliation loaded successfully.','success',true);
     }else{
      let message='Cash record saved.';
      if(form.dataset.cashAction==='open')message='Cash session opened.';
      else if(form.dataset.cashAction==='close')message='Cash session closed. Its Z report is ready.';
      else if(isMovement){
       const amount=(Math.abs(Number(data.amount_pence))/100).toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2});
       message=(data.type==='cash_out'?'Cash out':'Cash in')+' of £'+amount+(data.idempotent_replay?' was already recorded':' recorded')+' for till #'+data.cash_session_id+'.';
      }
      try{sessionStorage.setItem('ra-financial-feedback',message);}catch(e){}
      window.location.reload();
     }
    }catch(err){
     if(isGet && submittedVersion!==reportVersion)return;
     const message=isMovement && (err.name==='TypeError' || err.name==='SyntaxError')?'We could not confirm whether this cash movement was recorded. Retry the same entry before starting a new one.':(err.message||'Unable to save. Please retry.');
     show(message,'error',isGet);
    }
    finally{delete form.dataset.submitting;button.disabled=false;button.textContent=oldLabel;}
   });
  });
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready);else ready();
})();
</script>
@endif

{{-- FINANCIAL WORKFLOW CLEANUP 2026 --}}
<style>
/* Keep modifications local to the Financial dashboard. */
#ra-financial-actions .ra-workflow-hint{background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;border-radius:10px;padding:12px 14px;margin:10px 0 16px;font-size:13px;line-height:1.5}
#ra-financial-actions .r17-form>label{display:block;grid-column:1/-1;margin-top:3px}
#ra-financial-actions .r17-form>button{min-height:40px}
#ra-financial-actions .r17-form input:focus,#ra-financial-actions .r17-form select:focus,#ra-financial-actions .r17-form textarea:focus{outline:2px solid #93c5fd;outline-offset:1px}
@media(max-width:720px){
 #ra-cash-page .table-wrap{overflow:visible!important;width:100%;max-width:100%}
 #ra-cash-page .table-wrap table.ra-responsive-table,#ra-cash-page .table-wrap table.ra-responsive-table tbody,#ra-cash-page .table-wrap table.ra-responsive-table tr,#ra-cash-page .table-wrap table.ra-responsive-table td{display:block!important;width:100%!important;min-width:0!important;box-sizing:border-box}
 #ra-cash-page .table-wrap table.ra-responsive-table thead{display:none!important}
 #ra-cash-page .table-wrap table.ra-responsive-table tr{border:1px solid #e2e8f0;border-radius:9px;background:#fff;margin:10px 0;padding:6px 10px}
 #ra-cash-page .table-wrap table.ra-responsive-table td{border:0!important;padding:8px 4px!important;white-space:normal!important;overflow-wrap:anywhere;display:flex!important;gap:12px;justify-content:space-between;text-align:right!important}
 #ra-cash-page .table-wrap table.ra-responsive-table td::before{content:attr(data-ra-label);color:#64748b;font-weight:600;min-width:90px;max-width:50%;text-align:left}
 #ra-cash-page .table-wrap table.ra-responsive-table td[colspan]{display:block!important;text-align:left!important}
 #ra-cash-page .table-wrap table.ra-responsive-table td[colspan]::before{display:none}
}
</style>
<script>
(function(){
 function apply(){
  document.querySelectorAll('#ra-cash-page .table-wrap table').forEach(function(table){
   if(table.classList.contains('ra-responsive-table'))return;
   var headings=Array.from(table.querySelectorAll('thead th')).map(function(h){return h.textContent.trim();});
   if(!headings.length)return;
   table.querySelectorAll('tbody tr').forEach(function(tr){
    Array.from(tr.querySelectorAll('td')).forEach(function(td,i){if(!td.hasAttribute('colspan'))td.setAttribute('data-ra-label',headings[i]||'Detail');});
   });
   table.classList.add('ra-responsive-table');
  });
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',apply);else apply();
})();
</script>
</div>
@endsection
