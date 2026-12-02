@extends('ra.layout')
@section('title','Wholesale Product Images')
@section('content')
<div style="max-width:1100px;margin:auto">
<div class="eyebrow">W68 / SUPPLIER IMAGES</div><h1>Product image submissions</h1>
<p>Upload one photo per approved/paused listing. Each upload needs Superadmin approval. Images are private until approved; buyer visibility also requires active approved listing.</p>
@if(session('success'))<div class="notice success">{{session('success')}}</div>@endif
@if(session('error'))<div class="notice error">{{session('error')}}</div>@endif
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<section class="card"><h2>My wholesale listings</h2>
@forelse($items as $p)
<div style="padding:15px 0;border-top:1px solid #dbeafe;display:flex;flex-wrap:wrap;align-items:center;gap:16px;justify-content:space-between">
<div><strong>{{ $p->name }}</strong><div style="color:#64748b">SKU {{ $p->sku }} · {{ ucfirst($p->status) }}</div></div>
<form method="POST" action="{{ route('ra.wholesale.images.submit',$p->id) }}" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;align-items:center;gap:9px">@csrf
<label>JPG, PNG or WebP (max 2MB) <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button class="btn" type="submit">Submit for review</button>
</form></div>
@empty<p>No approved or paused supplier listings.</p>@endforelse
{{ $items->links() }}
</section>
<section class="card" style="margin-top:20px"><h2>Recent image submissions</h2>
<div style="overflow-x:auto"><table style="width:100%;text-align:left"><thead><tr><th>Photo</th><th>Product</th><th>Status</th><th>Submitted</th><th>Review note</th></tr></thead><tbody>
@forelse($history as $i)<tr><td><img src="{{ route('ra.wholesale.images.file',$i->id) }}" width="70" height="70" style="object-fit:contain" alt="Supplier submitted product photo"></td><td>{{ $i->name }} / {{ $i->sku }}</td><td>{{ $i->status }}</td><td>{{ $i->created_at }}</td><td>{{ $i->review_note ?: '—' }}</td></tr>
@empty<tr><td colspan="5">No submissions yet.</td></tr>@endforelse
</tbody></table></div></section>
</div>
@endsection
