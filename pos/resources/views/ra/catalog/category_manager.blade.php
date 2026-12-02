@extends('ra.layout')
@section('title','Manage Categories')
@section('topbar','Categories')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Shared Categories &amp; Subcategories</h1><p class="sub">Create a category once and use it in Buy From Us, Sell To Us, Repair Services and Accessories within this shop. Older category assignments are preserved.</p></div><a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue</a></div>
@if($canEdit)
<div class="card"><h2>Create category or subcategory</h2>
<form method="POST" action="{{ route('ra.catalog.category') }}" enctype="multipart/form-data">@csrf
<div class="form-grid">
<div class="field"><label>Parent category (optional)</label><select name="parent_id" id="categoryParent"><option value="">Top level category</option>
@foreach($categories as $cat)
@if($cat->parent_id === null && $cat->active && !in_array($cat->id,$junkIds))
<option value="{{ $cat->id }}">{{ $cat->name }}</option>
@endif
@endforeach
</select></div>
<div class="field"><label>Name</label><input name="name" maxlength="120" required placeholder="Chargers"></div>
<div class="field"><label>Image (optional)</label><input type="file" name="image" accept="image/png,image/jpeg,image/webp"></div></div>
<button class="btn" type="submit">Create category</button></form></div>
@endif
<div class="card" data-cat-lib-tools="v1">
<h2>Find and filter categories</h2>
<p class="tiny">Search the existing shop category library without changing records. Create, edit, Junk and Restore remain available in each matching row.</p>
<div class="form-grid">
<div class="field"><label for="category-library-search">Search by category, parent or ID</label><input id="category-library-search" type="search" autocomplete="off" placeholder="Search 7 categories..."></div>
<div class="field"><label for="category-library-status">Status</label><select id="category-library-status"><option value="all">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option><option value="junk">Junk</option></select></div>
<div class="field"><label for="category-library-level">Hierarchy</label><select id="category-library-level"><option value="all">All levels</option><option value="top">Top-level categories</option><option value="child">Subcategories</option></select></div>
</div>
<div class="tiny" id="category-library-count" role="status" aria-live="polite"></div>
<button class="btn light small" type="button" id="category-library-reset">Clear filters</button>
</div>
<div class="card"><h2>Master category library</h2><p class="tiny">Legacy categories from all sections are available in the same shared library. Existing duplicates are kept rather than automatically merged, to protect product and device links.</p><div class="scroll"><table><thead><tr><th>Category</th><th>Parent</th><th>Manage</th></tr></thead><tbody>
@forelse($categories as $cat)
<tr data-cat-item="1" data-cat-search="{{ mb_strtolower($cat->name.' '.($cat->parent_id ? ($categories->firstWhere('id',$cat->parent_id)->name ?? '') : '').' #'.$cat->id) }}" data-cat-status="{{ in_array($cat->id,$junkIds) ? 'junk' : (!$cat->active ? 'inactive' : 'active') }}" data-cat-level="{{ $cat->parent_id ? 'child' : 'top' }}"><td>{{ $cat->name }} @if(in_array($cat->id,$junkIds)) <span class="pill archived">Junk</span> @elseif(!$cat->active) <span class="pill archived">Inactive</span> @endif</td><td>{{ $cat->parent_id ? ($categories->firstWhere('id',$cat->parent_id)->name ?? 'Parent unavailable') : 'Top level' }}</td><td>
@if($canEdit && !in_array($cat->id,$junkIds))
<details class="details"><summary>Edit name / parent</summary>
<form class="js-category-edit-form" data-original-parent="{{ $cat->parent_id ?? '' }}" method="POST" action="{{ route('ra.catalog.category.update',$cat->id) }}" enctype="multipart/form-data">
@csrf
@method('PATCH')
<p class="tiny">Editing category <strong>#{{ $cat->id }}</strong> — current parent:
<strong>{{ $cat->parent_id ? (($categories->firstWhere('id',$cat->parent_id)->name ?? 'Unavailable').' (#'.$cat->parent_id.')') : 'Top level' }}</strong>.
To move it, select a different parent below. Changing the name alone does not change its parent.</p>
<div class="field"><label>Category name</label><input name="name" value="{{ $cat->name }}" maxlength="120" required></div>
<div class="field"><label>Parent category — choose the new location</label>
<select name="parent_id" class="js-category-parent">
<option value="" @selected($cat->parent_id === null)>Top level (no parent)</option>
@foreach($categories as $parent)
@if($parent->parent_id === null && $parent->id !== $cat->id && $parent->active && !in_array($parent->id,$junkIds))
<option value="{{ $parent->id }}" @selected((int)$cat->parent_id === (int)$parent->id)>{{ $parent->name }} (ID #{{ $parent->id }})</option>
@endif
@endforeach
</select>
<small class="field-help">Only active top-level categories in this shop may be parents. Categories with subcategories cannot themselves be moved underneath another category.</small>
</div>
<p class="tiny" data-category-preview aria-live="polite"></p>
<div class="field"><label>Replace image (optional)</label><input type="file" name="image" accept="image/png,image/jpeg,image/webp"><small class="field-help">Leave empty to keep the existing category image.</small></div>
<button type="submit" class="btn small">Save name and parent</button>
</form></details>
<form method="POST" action="{{ route('ra.category.junk',$cat->id) }}" style="margin-top:8px">@csrf<button class="btn danger small" type="submit" onclick="return confirm('Move this category to Junk?')">Move to Junk</button></form>
@elseif($canEdit && in_array($cat->id,$junkIds))
<form method="POST" action="{{ route('ra.category.restore',$cat->id) }}">@csrf<button class="btn soft small">Restore</button></form>
@if($canPurge)
<form method="POST" action="{{ route('ra.category.permanent',$cat->id) }}" style="margin-top:8px">@csrf @method('DELETE')<button class="btn danger small" type="submit" onclick="return confirm('Permanently delete this UNUSED category? This cannot be undone.')">Permanent Delete</button></form>
@endif
@endif
</td></tr>
@empty
<tr><td colspan="3">No categories yet.</td></tr>
@endforelse
</tbody></table></div></div>
<script>
(function () {
  'use strict';
  document.querySelectorAll('.js-category-edit-form').forEach(function(form) {
    const parent = form.querySelector('.js-category-parent');
    const name = form.querySelector('input[name="name"]');
    const preview = form.querySelector('[data-category-preview]');
    if (!parent || !name || !preview) return;
    const original = form.dataset.originalParent || '';
    function updatePreview() {
      const current = parent.options[parent.selectedIndex];
      preview.textContent = 'Will save: ' + name.value.trim() + ' — Parent: ' + (current ? current.textContent.trim() : 'Top level');
      if (parent.value !== original) preview.textContent += ' (parent will change)';
    }
    parent.addEventListener('change', updatePreview);
    name.addEventListener('input', updatePreview);
    form.addEventListener('submit', function(event) {
      if (parent.value !== original && !confirm('Move this category under "' + parent.options[parent.selectedIndex].textContent.trim() + '"? Product and device links will stay with the same category ID.')) {
        event.preventDefault();
      }
    });
    updatePreview();
  });
})();
</script>
<script>
/* K01-K02 CATEGORY LIBRARY SEARCH/FILTERS v1 — presentation-only; server authorization unchanged. */
(function () {
  'use strict';
  const input=document.getElementById('category-library-search');
  const status=document.getElementById('category-library-status');
  const level=document.getElementById('category-library-level');
  const counter=document.getElementById('category-library-count');
  const reset=document.getElementById('category-library-reset');
  if(!input || !status || !level || !counter || !reset) return;
  const rows=Array.from(document.querySelectorAll('tr[data-cat-item="1"]'));
  function apply(){
    const query=input.value.trim().toLocaleLowerCase();
    let shown=0;
    for(const row of rows){
      const match=(!query || (row.dataset.catSearch || '').toLocaleLowerCase().includes(query))
        && (status.value==='all' || row.dataset.catStatus===status.value)
        && (level.value==='all' || row.dataset.catLevel===level.value);
      row.hidden=!match;
      row.style.display=match?'':'none';
      if(match)shown++;
    }
    counter.textContent=shown+' of '+rows.length+' categories shown';
  }
  input.addEventListener('input',apply);
  status.addEventListener('change',apply);
  level.addEventListener('change',apply);
  reset.addEventListener('click',function(){input.value='';status.value='all';level.value='all';apply();input.focus()});
  apply();
})();
</script>
@endsection
