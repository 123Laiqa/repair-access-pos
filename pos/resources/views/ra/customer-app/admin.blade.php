@extends('ra.layout')
@section('title','Customer app listings')
@section('topbar','Customer app listings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Customer app listings</h1><p class="sub">Shops that asked to appear in the shared customer app. A listing is visible to customers only while it is live.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
<section class="card"><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Link</th><th>Status</th><th>App orders</th><th></th></tr></thead><tbody>
@forelse($rows as $r)<tr><td>{{ $r->display_name }}<div class="table-sub">{{ $r->shop_name }}{{ $r->shop_status !== 'approved' ? ' (shop not approved)' : '' }}</div></td>
<td>/s/{{ $r->slug }}</td><td><span class="badge">{{ $r->status }}</span>@if($r->note)<div class="table-sub">{{ $r->note }}</div>@endif</td><td>{{ $counts[$r->id] ?? 0 }}</td>
<td><form method="post" action="{{ route('ra.admin.customer_app.review', $r->id) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">@csrf
@if(in_array($r->status, ['pending','paused'], true))<button class="btn small" name="action" value="publish">Publish</button>@endif
@if($r->status === 'published')<button class="btn small danger" name="action" value="pause">Pause</button>@endif
@if($r->status === 'pending')<button class="btn small secondary" name="action" value="reject">Ask for changes</button>@endif
@if(in_array($r->status, ['pending','published'], true))<input name="note" maxlength="500" placeholder="Note to the shop (optional)" aria-label="Note to the shop" style="min-width:200px">@endif
</form></td></tr>
@empty<tr><td colspan="5" class="empty">No shop has asked to be listed yet.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
