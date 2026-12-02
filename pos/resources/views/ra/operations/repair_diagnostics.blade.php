@extends('ra.layout')
@section('title','Repair Diagnostics')
@section('content')
<div class="pagehead"><div><h1>RA-R{{ $ticket->id }} — Diagnostics</h1><p>{{ $ticket->device_brand }} {{ $ticket->device_model }} · {{ $ticket->status }}</p></div></div>

@if(session('message'))<div class="card" style="background:#e8faee">{{ session('message') }}</div>
@endif


@if($errors->any())<div class="card" style="color:#a02222">{{ $errors->first() }}</div>
@endif

<div class="card"><h2>New diagnostic entry</h2><p>Internal repair observations only. No repair status or stock changes. Do not enter customer passwords.</p>

@if(!in_array($ticket->status,['completed','collected','cancelled'],true))<form method="post" action="{{ route('ra.repair_diag.save', \App\Support\RaRepairSlug::key($ticket->id)) }}">@csrf
<label>Result</label><select name="condition" required><option value="not_tested">Not fully tested</option><option value="pass">Pass</option><option value="fail">Issue found</option></select>
<label>Findings / diagnostic notes</label><textarea name="diagnosis" rows="5" required maxlength="3000" placeholder="Symptoms, checks and findings">{{ old('diagnosis') }}</textarea>
<div style="display:flex;flex-wrap:wrap;gap:14px;margin:12px 0">
@foreach(['power'=>'Power','display'=>'Display','battery'=>'Battery','charging'=>'Charging','network'=>'Network','camera'=>'Camera','data_warning'=>'Data protection warning discussed'] as $key=>$name)<label><input type="checkbox" name="{{ $key }}" value="1"> {{ $name }}</label>
@endforeach
</div><button class="btn" type="submit">Save diagnostic entry</button></form>@else<p>This repair is closed; new entries are blocked.</p>
@endif
</div>
<div class="card" style="margin-top:18px"><h2>Diagnostic history</h2>
@forelse($entries as $e)<div style="padding:14px 0;border-bottom:1px solid #e1eaf6"><strong>{{ strtoupper($e->condition) }}</strong> · {{ $e->created_at }} · {{ $e->author??'Staff' }}<p style="white-space:pre-wrap">{{ $e->diagnosis }}</p><small>Checked: {{ collect(json_decode($e->checklist,true)??[])->filter()->keys()->implode(', ')?:'None' }}</small></div>
@empty
<p>No diagnostics recorded.</p>
@endforelse
</div><p><a href="{{ route('ra.repair_board') }}">Back to Jobs Board</a> · <a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($ticket->id)) }}">Repair ticket</a></p>
@endsection
