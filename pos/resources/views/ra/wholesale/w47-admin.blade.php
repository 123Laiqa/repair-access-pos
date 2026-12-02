@extends('ra.layout')
@section('title','Wholesale Reconciliation Cases')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W47 / SUPERADMIN</div><h1>Manual Reconciliation Cases</h1><p style="color:#64748b">Administrative evidence tracking only for reviewed indicative fee estimates. No verified payment, VAT invoice, payable commission, payout, accounting ledger or legal settlement is created.</p>
@if(session('success'))<section class="card" style="color:green">{{session('success')}}</section>@endif
@if(session('error'))<section class="card" style="color:#b91c1c">{{session('error')}}</section>@endif
@if($errors->any())<section class="card" style="color:#b91c1c">{{implode(' · ',$errors->all())}}</section>@endif
@forelse($rows as $o)<section class="card" style="margin:14px 0"><h2>Enquiry #{{$o->order_id}} · {{$o->product_name}}</h2><p>Buyer {{$o->buyer_name}} · Supplier {{$o->supplier_name}}</p><p>Reviewed estimate #{{$o->fee_id}} · Base £{{$o->indicative_base}} · Indicative fee £{{$o->indicative_fee}} ({{number_format($o->rate_basis_points/100,2)}}%)</p>
@if($o->case_id)
<p><b>Case #{{$o->case_id}} · {{str_replace('_',' ',ucfirst($o->case_status))}}</b></p>
@if($o->external_reference)<p>Externally reported reference: {{$o->external_reference}} (unverified)</p>@endif
@if($o->evidence_note)<p>Evidence note: {{$o->evidence_note}}</p>@endif
@if($o->decision_note)<p>Decision note: {{$o->decision_note}}</p>@endif
@if(in_array($o->case_status,['evidence_pending','evidence_recorded']))<form method="POST" action="{{route('ra.wholesale.reconcile.update',$o->case_id)}}">@csrf
@if($o->case_status==='evidence_pending')<label>External reference (required to record evidence)<input class="form-control" style="width:100%" type="text" name="external_reference" maxlength="120" placeholder="Test reference only — never card/bank credentials"></label>@endif
<label>Audit note (required)<textarea class="form-control" style="width:100%" minlength="10" maxlength="800" name="note" required></textarea></label>
@if($o->case_status==='evidence_pending')<button class="btn btn-primary" name="action" value="record_evidence">Record unverified evidence</button>@else<button class="btn btn-primary" name="action" value="close_review">Close administrative review (NOT settled)</button>@endif
<button class="btn" name="action" value="flag_discrepancy">Flag discrepancy</button></form>@endif
@else<form method="POST" action="{{route('ra.wholesale.reconcile.create',$o->fee_id)}}">@csrf<label>Opening note<textarea class="form-control" style="width:100%" minlength="10" maxlength="800" name="note" required></textarea></label><button class="btn btn-primary">Open reconciliation case</button></form>@endif
</section>@empty<section class="card">No reviewed fee estimates eligible.</section>@endforelse {{$rows->links()}}
<h2>Recent audit history</h2>@forelse($events as $e)<section class="card" style="margin:10px 0">Case #{{$e->case_id}} · {{$e->event_type}} · {{$e->from_status??'new'}} → {{$e->to_status}} · User #{{$e->actor_user_id}} · {{$e->created_at}}<p>{{$e->note}}</p></section>@empty<p>No reconciliation events yet.</p>@endforelse
</div>
@endsection
