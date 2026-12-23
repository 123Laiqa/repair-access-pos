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
@if(\App\Support\RaSimpler::on())
  <div class="actions">
    @if($canCreate)<a href="{{ route('ra.fast_repair') }}" class="btn">Book repair</a>@endif
    @php $boss = in_array(auth()->user()->ra_role, ['owner','manager'], true); $rest = array_filter([
        $canCreate ? [request()->boolean('advanced') ? 'Close advanced ticket' : 'Advanced ticket', request()->boolean('advanced') ? route('ra.repairs') : route('ra.repairs', ['advanced' => 1])] : null,
        $tools ? ['Calendar', route('ra.tickets.calendar')] : null,
        $tools && $boss ? ['Ticket statuses', route('ra.tickets.statuses')] : null,
        $boss && \Illuminate\Support\Facades\Schema::hasTable('ra_repair_packaging') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'repair-packaging') ? ['Postal packaging', route('ra.packaging.index')] : null,
        $boss && Route::has('ra.record-files.index') ? ['Repair spreadsheets', route('ra.record-files.index', ['domain' => 'repairs'])] : null]); @endphp
    @if($rest)<details class="sx-more"><summary class="btn light">More</summary><div>@foreach($rest as [$label, $url])<a href="{{ $url }}">{{ $label }}</a>@endforeach</div></details>@endif
  </div>
</div>
@else
  <div class="actions">
    @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.record-files.index'))<a class="btn light" href="{{ route('ra.record-files.index', ['domain'=>'repairs']) }}">Repair spreadsheets</a>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Schema::hasTable('ra_repair_packaging') && \App\Support\RaShopFeatures::allows((int)auth()->user()->ra_shop_id, 'repair-packaging'))
    <a class="btn light" href="{{ route('ra.packaging.index') }}">Postal packaging</a>
@endif
    @if($tools)<a class="btn light" href="{{ route('ra.tickets.calendar') }}">Calendar</a>@if(in_array(auth()->user()->ra_role, ['owner','manager'], true))<a class="btn light" href="{{ route('ra.tickets.statuses') }}">Ticket statuses</a>@endif @endif
    @if($canCreate)<a href="{{ route('ra.fast_repair') }}" class="btn">＋ New Repair</a>@endif
    @if($canCreate)<a href="{{ request()->boolean('advanced') ? route('ra.repairs') : route('ra.repairs',['advanced'=>1]) }}" class="btn light">{{ request()->boolean('advanced') ? 'Close advanced form' : 'Advanced Ticket' }}</a>@endif
  </div>
</div>
@endif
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
@php
    $simpler = \App\Support\RaSimpler::on();
    $stage = fn ($v) => $simpler && $v === 'ready' ? 'Ready to collect' : ucwords(str_replace('_', ' ', $v));
    $needs = ['ready' => 'ready to collect', 'waiting' => 'waiting for a part or a yes', 'late' => 'due today or late'];
    $here = fn (array $with) => route('ra.repairs', array_filter($with + ['q' => request('q'), 'status' => request('status'), 'view' => request('view')] + ($simpler ? ['need' => request('need')] : []) + ($tools ? request()->only(['period', 'show', 'tech']) : []), fn ($v) => $v !== null && $v !== ''));
@endphp
<style>
.rp-switch{display:flex;gap:6px}.rp-switch a{padding:8px 13px;border:1px solid #c9d6e3;border-radius:9px;color:#102641;font-weight:700;font-size:13px}.rp-switch a[aria-current],.rp-stages a[aria-current]{background:#eaf4ff;border-color:#2583eb;color:#0f4f94}
.rp-stages{display:flex;flex-wrap:wrap;gap:7px;margin:0 0 16px}.rp-stages a{display:flex;justify-content:space-between;gap:10px;padding:8px 12px;border:1px solid #d6e2ee;border-radius:9px;color:#33475b;font-weight:650;font-size:13px}
.rp-body{min-width:0}@media(min-width:901px){.rp-left{display:grid;grid-template-columns:190px minmax(0,1fr);gap:20px;align-items:start}.rp-left .rp-stages{flex-direction:column}}
.rp-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}.rp-job{display:block;border:1px solid #d6e2ee;border-radius:12px;background:#fff;padding:13px;color:#33475b;font-size:13px}.rp-job:hover{border-color:#2583eb}.rp-job b{display:block;color:#122c49;font-size:14.5px;margin:3px 0;overflow-wrap:anywhere}.rp-job .r{display:flex;justify-content:space-between;gap:8px;align-items:center;margin-top:9px}
.rp-board{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(230px,1fr);gap:12px;overflow-x:auto;padding-bottom:8px}.rp-col{background:#f1f6fb;border-radius:14px;padding:11px;display:flex;flex-direction:column;gap:9px;min-width:0}.rp-col h3{margin:0 2px;font-size:14px;display:flex;justify-content:space-between}
@media(max-width:700px){.rp-board{grid-auto-flow:row;grid-auto-columns:auto}}
</style>
<div class="card">
  <div class="pagehead"><div><h2>All repair tickets</h2><p class="sub">Search by ticket number, customer, device or repair issue.</p></div><nav class="rp-switch" aria-label="Show repairs as">@foreach(['table' => 'Table', 'cards' => 'Cards', 'board' => 'Board'] as $k => $n)<a href="{{ $here(['view' => $k]) }}" @if($view === $k) aria-current="true" @endif>{{ $n }}</a>@endforeach</nav></div>
  <form method="GET" action="{{ route('ra.repairs') }}" class="form-grid" style="align-items:end;gap:12px;margin-bottom:19px">@if(request("view"))<input type="hidden" name="view" value="{{ $view }}">@endif
    <div class="field" style="margin:0"><label for="repair_search">Search repairs</label><input id="repair_search" name="q" type="search" maxlength="100" value="{{ request('q') }}" placeholder="Ticket #, iPhone 17, customer or fault"></div>
    <div class="actions" style="align-items:end;flex-wrap:wrap">
      <div class="field" style="margin:0;min-width:180px;flex:1"><label for="repair_status">Status</label><select id="repair_status" name="status"><option value="">All statuses</option>@if($tools)@include('ra.tickets._options', ['statuses' => $ticketStatuses, 'now' => (int) ltrim((string) request('status'), 's')])@else @foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ $stage($status) }}</option>@endforeach @endif</select></div>
      @if($tools)<div class="field" style="margin:0;min-width:140px"><label for="r-show">Show</label><select id="r-show" name="show"><option value="">All jobs</option>@foreach(['rush' => 'Rush jobs', 'overdue' => 'Overdue', 'due' => 'Due today', 'unassigned' => 'No technician'] as $k => $n)<option value="{{ $k }}" @selected(request('show') === $k)>{{ $n }}</option>@endforeach</select></div>
      @if($canCreate && $technicians->isNotEmpty())<div class="field" style="margin:0;min-width:150px"><label for="r-tech">Technician</label><select id="r-tech" name="tech"><option value="">Everyone</option>@foreach($technicians as $t)<option value="{{ $t->id }}" @selected((int) request('tech') === (int) $t->id)>{{ $t->name }}</option>@endforeach</select></div>@endif
      <div class="field" style="margin:0;min-width:140px"><label for="r-per">Booked in</label><select id="r-per" name="period"><option value="">Any time</option>@foreach(['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days'] as $k => $n)<option value="{{ $k }}" @selected((string) request('period') === (string) $k)>{{ $n }}</option>@endforeach</select></div>@endif
      <button class="btn" type="submit">Search & Filter</button>
      <a class="btn light" href="{{ route('ra.repairs') }}">Clear</a>
    </div>
  </form>
  @if($simpler && isset($needs[request('need')]))<p class="notice">Showing: {{ $needs[request('need')] }}. <a href="{{ $here(['need' => null]) }}">Show all repairs</a></p>@endif
  <div class="{{ $filters === 'left' ? 'rp-left' : '' }}">
  @if($stageCounts !== null)<nav class="rp-stages" aria-label="Stage"><a href="{{ route('ra.repairs', array_filter(['q' => request('q'), 'view' => request('view')])) }}" @if(!request('status')) aria-current="true" @endif>All <span>{{ $stageCounts->sum() }}</span></a>@foreach($statuses as $s)<a href="{{ $here(['status' => $s]) }}" @if(request('status') === $s) aria-current="true" @endif>{{ $stage($s) }} <span>{{ $stageCounts[$s] ?? 0 }}</span></a>@endforeach</nav>@endif
  <div class="rp-body">
  @if($view === 'board')
  @php $columns = ['Booked in' => ['pending', 'diagnosing'], 'Waiting' => ['waiting_approval', 'waiting_parts'], 'In repair' => ['in_progress'], 'Ready to collect' => ['ready']]; $shown = $board->take($boardLimit); @endphp
  <div class="rp-board">@foreach($columns as $title => $in)@php $jobs = $shown->whereIn('status', $in); @endphp
    <section class="rp-col" aria-label="{{ $title }}"><h3>{{ $title }} <span>{{ $jobs->count() }}</span></h3>@forelse($jobs as $r)<a class="rp-job" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}"><span>#RA-R{{ $r->id }} · {{ $r->customer_name }}</span><b>@if($tools && $r->rush)Rush: @endif{{ $r->device_brand }} {{ $r->device_model }}</b>{{ \Illuminate\Support\Str::limit($r->fault, 70) }}<span class="r">@if($tools)@include('ra.tickets._pill', ['statuses' => $ticketStatuses, 'status' => $r->status, 'id' => $r->ra_ticket_status_id])@else<span class="pill">{{ $stage($r->status) }}</span>@endif<strong>£{{ number_format($r->quote_pence / 100, 2) }}</strong></span></a>@empty<p class="tiny">No jobs here.</p>@endforelse</section>@endforeach</div>
  <p class="tiny">Open jobs only.@if($board->count() > $boardLimit) Showing the newest {{ $boardLimit }}. Search to find older ones.@endif</p>
  @elseif($view === 'cards')
  <div class="rp-cards">@forelse($repairs as $r)<a class="rp-job" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}"><span>#RA-R{{ $r->id }} · {{ $r->customer_name }}</span><b>@if($tools && $r->rush)Rush: @endif{{ $r->device_brand }} {{ $r->device_model }}</b>{{ \Illuminate\Support\Str::limit($r->fault, 70) }}<span class="r">@if($tools)@include('ra.tickets._pill', ['statuses' => $ticketStatuses, 'status' => $r->status, 'id' => $r->ra_ticket_status_id])@else<span class="pill">{{ $stage($r->status) }}</span>@endif<strong>£{{ number_format($r->quote_pence / 100, 2) }}</strong></span></a>@empty<p class="empty">No repair tickets match your filters. <a href="{{ route('ra.repairs') }}">Clear filters</a></p>@endforelse</div>
  <div class="pagination">{{ $repairs->links() }}</div>
  @else
  @if($tools)@include('ra.tickets._table')@else
  <div class="table-wrap"><table>
    <thead><tr><th>Ticket</th><th>Device / Issue</th><th>Customer</th><th>Branch</th><th>Status</th><th>Quote</th><th>Action</th></tr></thead>
    <tbody>
      @forelse($repairs as $r)
        <tr>
          <td><a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}"><b>#RA-R{{ $r->id }}</b></a><div class="tiny">{{ $r->created_at }}</div></td>
          <td><b>{{ $r->device_brand }} {{ $r->device_model }}</b><div class="tiny">{{ \Illuminate\Support\Str::limit($r->fault,70) }}</div></td>
          <td>{{ $r->customer_name }}</td><td>{{ $r->branch_name }}</td>
          <td><span class="pill">{{ $stage($r->status) }}</span></td>
          <td>£{{ number_format($r->quote_pence/100,2) }}</td>
          <td><a class="btn light small" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}">View</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">No repair tickets match your filters. <a href="{{ route('ra.repairs') }}">Clear filters</a></td></tr>
      @endforelse
    </tbody>
  </table></div>
  <div class="pagination">{{ $repairs->links() }}</div>
  @endif
  @endif
  </div></div>
</div>
@endsection
