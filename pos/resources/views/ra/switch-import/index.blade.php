@extends('ra.layout')
@section('title', 'Move from another system')
@section('topbar', 'Move from another system')
@section('content')
<div class="pagehead"><div><h1>Move from another system</h1><p class="sub">Bring your customers and repair tickets over from RepairDesk, RepairShopr, Orderry or a spreadsheet. You check a preview before anything is added.</p></div>
<a class="btn light" href="{{ route('ra.migration.index') }}">Check other files first</a></div>
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<section class="card">
<h2>Upload an export</h2>
<p>Import customers first, then tickets, so each ticket joins the right customer. Customers already in Repair Access with the same email or phone are matched, not copied twice. Running the same file again adds nothing twice.</p>
<form action="{{ route('ra.switch.upload') }}" method="post" enctype="multipart/form-data" class="form-grid">
@csrf
<label>Old system<select name="source_system" required>@foreach($systems as $key => $label)<option value="{{ $key }}" @selected(old('source_system') === $key)>{{ $label }}</option>@endforeach</select></label>
<label>What the file holds<select name="kind" required>@foreach($kinds as $key => $label)<option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>@endforeach</select></label>
<label>Branch for repair tickets<select name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Export file<input type="file" name="file" accept=".csv,.xls,.xlsx" required></label>
<p><small>CSV, XLS or XLSX, up to {{ number_format(config('ra_switch_import.max_rows')) }} rows and {{ config('ra_switch_import.max_file_kb') / 1024 }} MB per file. Columns holding ID documents, card or bank details, passwords or device unlock codes are left out automatically.</small></p>
<div><button class="btn">Upload and preview</button></div>
</form>
<p>Using a spreadsheet? Start from the <a href="{{ route('ra.switch.template', 'customers') }}">customers template</a> or the <a href="{{ route('ra.switch.template', 'tickets') }}">repair tickets template</a>.</p>
</section>
@if($imports->isNotEmpty())
<section class="card">
<h2>Recent files</h2>
<div class="table-wrap"><table>
<thead><tr><th>File</th><th>From</th><th>Holds</th><th>State</th><th></th></tr></thead>
<tbody>@foreach($imports as $i)
@php($r = json_decode((string) $i->result, true) ?: [])
<tr><td>{{ $i->file_name }}</td><td>{{ $systems[$i->source_system] ?? $i->source_system }}</td><td>{{ $kinds[$i->kind] ?? $i->kind }}</td>
<td>@if($i->status === 'imported')Imported: {{ ($r['customers'] ?? 0) }} customers, {{ ($r['tickets'] ?? 0) }} tickets @else Waiting for your check @endif</td>
<td><a href="{{ route('ra.switch.show', $i->id) }}">Open</a></td></tr>
@endforeach</tbody></table></div>
</section>
@endif
@endsection
