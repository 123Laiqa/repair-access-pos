@extends('ra.layout')
@section('title','Master catalogue')
@section('topbar','Master catalogue & gallery')
@section('content')
<h1>Master catalogue &amp; gallery</h1>
<p><a href="{{ route('ra.master.manage') }}">Back to catalogue sections</a></p>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="card"><h2>Add catalogue entry</h2>
<form action="{{ route('ra.master.save') }}" method="POST" enctype="multipart/form-data">@csrf
<label>Level <select name="kind" id="master-kind">@foreach(['type'=>'Device type','brand'=>'Brand','series'=>'Series','model'=>'Model'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
<label>Under <select id="master-parent" name="parent_id"><option value="0">Catalogue</option>
@foreach($nodes as $n) @if($n->kind!=='model')
@php $parts=[$n->name]; $p=$n; while($p=$nodes->get($p->parent_id)){array_unshift($parts,$p->name);} @endphp
<option value="{{ $n->id }}" data-kind="{{ $n->kind }}">{{ implode(' › ',$parts) }}</option>@endif @endforeach</select></label>
<label>Name <input name="name" required maxlength="150"></label>
<label>Display order <input type="number" min="1" name="sort_order" value="100" required></label>
<button class="btn">Save draft</button></form></div>
<script>
const level=document.getElementById('master-kind'),parentSelect=document.getElementById('master-parent');
function filterParents(){
 const allowed={type:['root'],brand:['type'],series:['brand'],model:['brand','series']}[level.value];
 for(const option of parentSelect.options){option.disabled=option.hidden=!allowed.includes(option.dataset.kind||'root')}
 parentSelect.value=[...parentSelect.options].find(o=>!o.disabled)?.value||'';
}
level.onchange=filterParents;filterParents();
</script>
<form method="get"><input type="hidden" name="section" value="all"><label>Search catalogue <input maxlength="150" name="q" value="{{ request('q') }}"></label> <button class="btn">Search</button></form><div class="card"><table><thead><tr><th>Entry</th><th>Gallery</th><th>Publish</th></tr></thead><tbody>
@foreach($entries as $node)
<tr><td>{{ $nodes->get($node->parent_id)?->name }}<br><strong>{{ $node->name }}</strong><br>{{ ucfirst($node->kind) }}</td>
<td>@if($node->image_url)<img src="{{ $node->image_url }}" width="76" height="76" style="object-fit:contain" alt="{{ $node->name }}">@include('ra.catalog.master_credit')@endif
<details><summary>Edit entry or image</summary><form action="{{ route('ra.master.save') }}" method="POST" enctype="multipart/form-data">@csrf
@foreach(['id','parent_id','kind'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $node->$key }}">@endforeach
<label>Name <input name="name" required value="{{ $node->name }}"></label>
<label>Display order <input name="sort_order" type="number" min="1" required value="{{ $node->sort_order }}"></label>
<label>Image <input type="file" name="image" accept="image/png,image/jpeg,image/webp"></label>
<label>Photo credit and reuse permission <input name="credit" value="{{ $node->credit }}"></label>
<label>Source link <input type="url" name="source_url" value="{{ $node->source_url }}"></label>
<button class="btn">Save</button></form></details></td>
<td>@if($node->published)Published @else<form method="POST" action="{{ route('ra.master.publish',$node->id) }}">@csrf<button class="btn">Publish</button></form>@endif</td></tr>
@endforeach</tbody></table>{{ $entries->links() }}</div>
@endsection
