@extends('ra.layout')
@section('title','Accessories Junk')
@section('topbar','Accessories Junk')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Accessories Junk</h1><p class="sub">Move accessories to Junk, restore them, or permanently delete unused accessory products. Shared device models stay untouched.</p></div><a class="btn light" href="{{ route('ra.accessory.manage') }}">← Accessories Management</a></div>


<div class="card"><h2>Accessory products</h2><p class="tiny">Products with inventory or transaction history cannot be permanently deleted. Junk hides products from active selling; other POS screens must also be checked before production rollout.</p>
<div class="scroll"><table><thead><tr><th>Accessory</th><th>SKU</th><th>Status</th><th>Manage</th></tr></thead><tbody>
@forelse($products as $p)
<tr><td>{{ $p->name }}</td><td>{{ $p->sku }}</td><td>{{ $p->junk_id ? 'Junk' : ($p->is_active ? 'Active' : 'Archived') }}</td><td>
@if($canEdit)
@if($p->junk_id)
<form method="POST" action="{{ route('ra.accessory-junk.restore',$p->id) }}" style="display:inline-block">@csrf<button class="btn small" type="submit">Restore</button></form>
@if($canPurge)<form method="POST" action="{{ route('ra.accessory-junk.permanent',$p->id) }}" style="display:inline-block" onsubmit="return confirm('Permanently delete this unused accessory? This cannot be undone.');">@csrf @method('DELETE')<button class="btn light small" type="submit">Permanent Delete</button></form>@endif
@else
<form method="POST" action="{{ route('ra.accessory-junk.move',$p->id) }}" style="display:inline-block" onsubmit="return confirm('Move this accessory to Junk?');">@csrf<button class="btn light small" type="submit">Move to Junk</button></form>
@endif
@else — @endif
</td></tr>
@empty<tr><td colspan="4">No accessories found. Create an accessory in Accessories Management first.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
