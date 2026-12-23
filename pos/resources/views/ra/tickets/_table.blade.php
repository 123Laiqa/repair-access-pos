{{-- The tickets table with ticks, a column picker and changes to many tickets at once. --}}
@php($cols = ['device' => 'Device and issue', 'customer' => 'Customer', 'branch' => 'Branch', 'status' => 'Status', 'tech' => 'Technician', 'due' => 'Due', 'quote' => 'Quote'])
@php($today = now('Europe/London')->toDateString())
@php($people = $technicians->pluck('name', 'id'))
<style>.tb-bar{display:flex;gap:9px;flex-wrap:wrap;align-items:center;margin:0 0 12px}.tb-bar select,.tb-bar input[type=date]{width:auto;min-width:150px;max-width:100%}.tb-bar [hidden]{display:none}.tb-cols{position:relative;margin-left:auto}.tb-cols summary{list-style:none;cursor:pointer}.tb-cols div{position:absolute;right:0;z-index:20;background:#fff;border:1px solid var(--stroke);border-radius:12px;padding:12px 16px;box-shadow:0 10px 30px #1e447622;min-width:190px}.tb-cols label{display:flex;gap:9px;align-items:center;min-height:36px;white-space:nowrap}
.tb-t input[type=checkbox],.tb-cols input{width:18px;height:18px}.tb-tick{display:inline-flex;min-width:34px;min-height:34px;align-items:center;justify-content:center}.tb-rush{background:#fde2e1;color:#94231f;border-radius:6px;padding:2px 7px;font-size:11.5px;font-weight:800}.tb-late{color:#a32a25;font-weight:700}@media(max-width:700px){.tb-cols{margin-left:0}.tb-cols div{right:auto;left:0}}</style>
@if($canCreate)<form method="POST" action="{{ route('ra.tickets.bulk') }}" id="tb">@csrf</form>@endif
<div class="tb-bar">@if($canCreate)<strong id="tb-n">Tick tickets to change them together</strong><span id="tb-act" hidden style="display:contents">
<select name="do" form="tb" aria-label="What to change" id="tb-do"><option value="status">Change status</option><option value="tech">Assign technician</option><option value="due">Set due date</option><option value="rush">Mark as rush</option><option value="unrush">Remove rush</option></select>
<select name="status" form="tb" aria-label="New status" data-for="status">@include('ra.tickets._options', ['statuses' => $ticketStatuses, 'skip' => ['collected'], 'now' => 0])</select>
<select name="tech" form="tb" aria-label="Technician" data-for="tech" hidden><option value="">Unassigned queue</option>@foreach($technicians as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
<input type="date" name="due_date" form="tb" aria-label="Due date" data-for="due" min="{{ $today }}" value="{{ $today }}" hidden>
<button class="btn small" form="tb">Update</button></span>@endif
<details class="tb-cols"><summary class="btn light small">Columns</summary><div>@foreach($cols as $k => $n)<label><input type="checkbox" data-col="{{ $k }}" checked> {{ $n }}</label>@endforeach</div></details></div>
<div class="table-wrap"><table class="tb-t"><thead><tr>@if($canCreate)<th><label class="tb-tick"><input type="checkbox" id="tb-all" aria-label="Tick every ticket on this page"></label></th>@endif<th>Ticket</th>@foreach($cols as $k => $n)<th data-c="{{ $k }}">{{ $n }}</th>@endforeach</tr></thead><tbody>
@forelse($repairs as $r)@php($due = $r->due_date ? substr($r->due_date, 0, 10) : null)
<tr>@if($canCreate)<td><label class="tb-tick"><input type="checkbox" name="ids[]" value="{{ $r->id }}" form="tb" class="tb-one" aria-label="Tick ticket {{ $r->id }}"></label></td>@endif
<td><a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}"><b>#RA-R{{ $r->id }}</b></a> @if($r->rush)<span class="tb-rush">Rush</span>@endif<div class="tiny">{{ $r->pinned_at ? 'Pinned. ' : '' }}{{ \App\Services\RaStaffHours::local($r->created_at)->format('j M Y, H:i') }}</div></td>
<td data-c="device"><b>{{ $r->device_brand }} {{ $r->device_model }}</b><div class="tiny">{{ \Illuminate\Support\Str::limit($r->fault, 70) }}</div></td><td data-c="customer">{{ $r->customer_name }}</td><td data-c="branch">{{ $r->branch_name }}</td>
<td data-c="status">@include('ra.tickets._pill', ['statuses' => $ticketStatuses, 'status' => $r->status, 'id' => $r->ra_ticket_status_id])</td><td data-c="tech">{{ $r->assigned_to ? ($people[$r->assigned_to] ?? 'Staff #'.$r->assigned_to) : 'Nobody yet' }}</td>
<td data-c="due" style="white-space:nowrap">@if($due)<span @class(['tb-late' => $due < $today && !in_array($r->status, ['ready','completed','collected','cancelled'], true)])>{{ \Carbon\Carbon::parse($due)->format('j M') }}{{ $due < $today && !in_array($r->status, ['ready','completed','collected','cancelled'], true) ? ', late' : '' }}</span>@else Not set @endif</td><td data-c="quote">£{{ number_format($r->quote_pence / 100, 2) }}</td></tr>
@empty<tr><td colspan="9" class="empty">No repair tickets match your filters. <a href="{{ route('ra.repairs') }}">Clear filters</a></td></tr>@endforelse</tbody></table></div>
<div class="pagination">{{ $repairs->links() }}</div>
<script>
(()=>{const K='ra-ticket-columns',boxes=[...document.querySelectorAll('[data-col]')];let off=[];try{off=JSON.parse(localStorage.getItem(K))||[]}catch(e){}
const cols=()=>boxes.forEach(b=>document.querySelectorAll('.tb-t [data-c="'+b.dataset.col+'"]').forEach(c=>c.style.display=b.checked?'':'none'));
boxes.forEach(b=>{b.checked=!off.includes(b.dataset.col);b.addEventListener('change',()=>{cols();try{localStorage.setItem(K,JSON.stringify(boxes.filter(x=>!x.checked).map(x=>x.dataset.col)))}catch(e){}})});cols();
const all=document.getElementById('tb-all');if(!all)return;const ones=[...document.querySelectorAll('.tb-one')],n=document.getElementById('tb-n'),act=document.getElementById('tb-act'),what=document.getElementById('tb-do');
const show=()=>{const c=ones.filter(o=>o.checked).length;n.textContent=c?c+(c===1?' ticket ticked':' tickets ticked'):'Tick tickets to change them together';act.style.display=c?'contents':'none';all.checked=c&&c===ones.length};
const kind=()=>document.querySelectorAll('[data-for]').forEach(e=>{e.hidden=e.dataset.for!==what.value;e.disabled=e.hidden});
all.addEventListener('change',()=>{ones.forEach(o=>o.checked=all.checked);show()});ones.forEach(o=>o.addEventListener('change',show));what.addEventListener('change',kind);kind();show();
document.getElementById('tb').addEventListener('submit',e=>{const s=document.querySelector('[data-for=status]');if(what.value==='status'&&!confirm('Change '+ones.filter(o=>o.checked).length+' ticket(s) to "'+s.selectedOptions[0].text+'"? If automatic messages are on, customers may be told.'))e.preventDefault()})})();
</script>
