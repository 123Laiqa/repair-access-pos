@extends('ra.layout')
@section('title','Repair Tickets')
@section('topbar','Repair management')
@section('content')
<div class="pagehead">
  <div>
    <div class="eyebrow">Repair management</div>
    <h1>Repair tickets</h1>
    <p class="sub">Find a repair, check progress or open a new counter booking.</p>
  </div>
  <div class="actions">
    @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.record-files.index'))<a class="btn light" href="{{ route('ra.record-files.index', ['domain'=>'repairs']) }}">Repair spreadsheets</a>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Schema::hasTable('ra_repair_packaging') && \App\Support\RaShopFeatures::allows((int)auth()->user()->ra_shop_id, 'repair-packaging'))
    <a class="btn light" href="{{ route('ra.packaging.index') }}">Postal packaging</a>
@endif
    @if($canCreate)<a href="{{ route('ra.fast_repair') }}" class="btn">＋ New Repair</a>@endif
    @if($canCreate)<a href="{{ request()->boolean('advanced') ? route('ra.repairs') : route('ra.repairs',['advanced'=>1]) }}" class="btn light">{{ request()->boolean('advanced') ? 'Close advanced form' : 'Advanced Ticket' }}</a>@endif
  </div>
</div>
@if($canCreate && request()->boolean('advanced'))
<div class="card" id="advanced-repair-form">
  <div class="pagehead"><div><h2>Advanced repair ticket</h2><p class="sub">Use this only when you need the full manual intake form.</p></div><a href="{{ route('ra.fast_repair') }}" class="btn soft">Use fast booking</a></div>
  @if($branches->isEmpty() || $customers->isEmpty())
    <div class="notice error">An active branch and a customer are required. <a href="{{ route('ra.customers') }}">Create a customer</a>.</div>
  @endif
  <form method="POST" action="{{ route('ra.repairs.create') }}">@csrf
    <div class="form-grid">
      <div class="field"><label for="advanced_branch">Branch *</label><select id="advanced_branch" required name="branch_id"><option value="">Choose branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id')==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
      <div class="field"><label for="advanced_customer">Customer *</label><select id="advanced_customer" required name="customer_id"><option value="">Choose customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id')==$c->id)>{{ $c->name }} — {{ $c->phone }}</option>@endforeach</select></div>
      <div class="field"><label for="advanced_brand">Device brand *</label><input id="advanced_brand" required maxlength="100" name="device_brand" value="{{ old('device_brand') }}"></div>
      <div class="field"><label for="advanced_model">Device model *</label><input id="advanced_model" required maxlength="130" name="device_model" value="{{ old('device_model') }}"></div>
      <div class="field"><label for="advanced_imei">IMEI / Serial (optional)</label><input data-camera-scan id="advanced_imei" maxlength="120" name="imei_serial" value="{{ old('imei_serial') }}"></div>
      <div class="field"><label for="advanced_quote">Quote (£)</label><input id="advanced_quote" required name="quote" value="{{ old('quote','0.00') }}" inputmode="decimal"></div>
      <div class="field"><label for="advanced_assigned">Technician (optional)</label><select id="advanced_assigned" name="assigned_to"><option value="">Unassigned</option>@foreach($technicians as $t)<option value="{{ $t->id }}" @selected(old('assigned_to')==$t->id)>{{ $t->name }}</option>@endforeach</select></div>
      <div class="field"><label for="advanced_due">Due date (optional)</label><input id="advanced_due" type="date" name="due_date" value="{{ old('due_date') }}"></div>
      <div class="field full"><label for="advanced_fault">Fault / customer issue *</label><textarea id="advanced_fault" name="fault" required maxlength="3000">{{ old('fault') }}</textarea></div>
      <div class="field full"><label for="advanced_notes">Internal notes (optional)</label><textarea id="advanced_notes" name="notes" maxlength="3000">{{ old('notes') }}</textarea></div>
      @if(\App\Services\RaCustomerRecords::counterOptInEnabled())
      <div class="field full" id="advanced-marketing-optin"><label><input type="checkbox" name="marketing_opt_in" value="1"> {{ config('ra_marketing_consent.wording') }}</label><p class="tiny">Only tick if the customer says yes.</p></div>
      @endif
    </div>
    <button class="btn" @disabled($branches->isEmpty() || $customers->isEmpty())>Create advanced ticket</button>
  </form>
</div>
@endif
<div class="card">
  <div class="pagehead"><div><h2>All repair tickets</h2><p class="sub">Search by ticket number, customer, device or repair issue.</p></div></div>
  <form method="GET" action="{{ route('ra.repairs') }}" class="form-grid" style="align-items:end;gap:12px;margin-bottom:19px">
    <div class="field" style="margin:0"><label for="repair_search">Search repairs</label><input id="repair_search" name="q" type="search" maxlength="100" value="{{ request('q') }}" placeholder="Ticket #, iPhone 17, customer or fault"></div>
    <div class="actions" style="align-items:end;flex-wrap:wrap">
      <div class="field" style="margin:0;min-width:180px;flex:1"><label for="repair_status">Status</label><select id="repair_status" name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
      <button class="btn" type="submit">Search & Filter</button>
      <a class="btn light" href="{{ route('ra.repairs') }}">Clear</a>
    </div>
  </form>
  <div class="table-wrap"><table>
    <thead><tr><th>Ticket</th><th>Device / Issue</th><th>Customer</th><th>Branch</th><th>Status</th><th>Quote</th><th>Action</th></tr></thead>
    <tbody>
      @forelse($repairs as $r)
        <tr>
          <td><a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}"><b>#RA-R{{ $r->id }}</b></a><div class="tiny">{{ $r->created_at }}</div></td>
          <td><b>{{ $r->device_brand }} {{ $r->device_model }}</b><div class="tiny">{{ \Illuminate\Support\Str::limit($r->fault,70) }}</div></td>
          <td>{{ $r->customer_name }}</td><td>{{ $r->branch_name }}</td>
          <td><span class="pill">{{ ucwords(str_replace('_',' ',$r->status)) }}</span></td>
          <td>£{{ number_format($r->quote_pence/100,2) }}</td>
          <td><a class="btn light small" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}">View</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">No repair tickets match your filters. <a href="{{ route('ra.repairs') }}">Clear filters</a></td></tr>
      @endforelse
    </tbody>
  </table></div>
  <div class="pagination">{{ $repairs->links() }}</div>
</div>
@endsection
