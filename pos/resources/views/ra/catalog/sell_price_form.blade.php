@php($selectedModel=$models->firstWhere('id',(int)old('device_id',$value->device_id??0)))
<form method="post" action="{{ isset($source)?route('ra.sell.conditions.resolve-unmapped',$source['id']):($value?route('ra.sell.update',$value->id):route('ra.sell.store')) }}" id="sell-price-form">@csrf
@if(isset($source))<input type="hidden" name="version" value="{{ $source['version'] }}">@elseif($value)@method('PATCH')@endif
<div class="form-grid">
<div class="field"><label for="sell-type">Device type</label><select id="sell-type" required><option value="">Select type</option>
@foreach($types as $t)<option value="{{ $t->id }}" @selected(($selectedModel->device_type_id??null)==$t->id)>{{ $t->name }}</option>@endforeach</select></div>
<div class="field"><label for="sell-brand">Brand</label><select id="sell-brand" required><option value="">Select brand</option>
@foreach($brands as $b)<option value="{{ $b->id }}" data-type="{{ $b->device_type_id }}" @selected(($selectedModel->device_brand_id??null)==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="sell-model">Device model</label><select id="sell-model" name="device_id" required><option value="">Select model</option>
@foreach($models as $m)<option value="{{ $m->id }}" data-type="{{ $m->device_type_id }}" data-brand="{{ $m->device_brand_id }}" @selected(($selectedModel->id??null)==$m->id)>{{ $m->model }}</option>@endforeach</select></div>
<div class="field"><label for="sell-condition">Condition</label><select required name="trade_condition_id" id="sell-condition" data-selected="{{ old('trade_condition_id',$value->trade_condition_id??'') }}"><option value="">Select condition</option>
@foreach($conditions as $candidate)<option value="{{ $candidate['id'] }}" @selected(old('trade_condition_id',$value->trade_condition_id??null)==$candidate['id'])>{{ $candidate['name'] }}</option>@endforeach</select>
<small id="sell-condition-help" aria-live="polite">Choose a device to see its conditions.</small><ul id="sell-condition-bullets"></ul>
@if(auth()->user()->ra_role==='owner')<a href="{{ route('ra.sell.conditions.index') }}">Manage conditions</a>@endif</div>
@unless(isset($source))<div class="field"><label for="sell-category">Shared category (optional)</label><select id="sell-category" name="category_id"><option value="">No category</option>
@foreach($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id',$value->category_id??null)==$cat->id)>{{ $cat->parent_id?'↳ ':'' }}{{ $cat->name }}</option>@endforeach</select></div>@endunless
@foreach(['storage_gb'=>['Storage (GB)',[16,32,64,128,256,512,1024,2048]],'memory_gb'=>['RAM (GB)',[1,2,3,4,6,8,12,16,24,32,64]]] as $field=>[$caption,$numbers])
<div class="field"><label for="sell-{{ $field }}">{{ $caption }}</label><input id="sell-{{ $field }}" type="number" name="{{ $field }}" min="0" max="65535" step="1" list="sell-{{ $field }}-values" value="{{ old($field,$value->$field??'') }}"><datalist id="sell-{{ $field }}-values">@foreach($numbers as $n)<option value="{{ $n }}">@endforeach</datalist></div>
@endforeach
<div class="field"><label for="sell-colour">Colour</label><input id="sell-colour" name="colour" maxlength="80" list="sell-colours" value="{{ old('colour',$value->colour??'') }}"><datalist id="sell-colours">@foreach(['Black','White','Blue','Silver','Gold','Grey','Green','Red','Purple','Pink','Titanium'] as $colour)<option value="{{ $colour }}">@endforeach</datalist></div>
<div class="field"><label for="sell-offer">Offer (£)</label><input id="sell-offer" name="offer" type="number" required min="0" max="99999999.99" step="0.01" value="{{ old('offer',$value?number_format($value->offer_pence/100,2,'.',''):'') }}"></div>
<div class="field"><label><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active',$value->active??true))> Active valuation</label></div>
<div class="field"><label><input type="hidden" name="publish_website" value="0"><input type="checkbox" name="publish_website" value="1" @checked(old('publish_website',$value->publish_website??!isset($source)))> Show on website for trade-in</label></div>
@if(isset($source))<div class="field"><label><input type="checkbox" name="reviewed" value="1" required> I checked the device, condition, specifications and replacement offer.</label></div>
@else<div class="field"><label for="sell-notes">Internal notes (optional)</label><textarea id="sell-notes" name="notes" maxlength="3000">{{ old('notes',$value->notes??'') }}</textarea></div>@endif
</div><button type="submit" class="btn">{{ isset($source)?'Save replacement offer':($value?'Save changes':'Save valuation') }}</button>
</form>
<script>
(() => {
    const types=document.getElementById('sell-type'), brands=document.getElementById('sell-brand'), models=document.getElementById('sell-model');
    const select=document.getElementById('sell-condition'), bullets=document.getElementById('sell-condition-bullets'), help=document.getElementById('sell-condition-help');
    const conditions={{ Illuminate\Support\Js::from($conditions) }};
    function visible(control,filter) {
        for (const option of control.options) { if (!option.value) continue; option.hidden=!filter(option); option.disabled=option.hidden; }
        if (control.selectedOptions[0]?.disabled) control.value='';
    }
    function describe() {
        bullets.replaceChildren();
        const current=conditions.find(c=>String(c.id)===select.value);
        if (current) for (const text of current.bullets) { const li=document.createElement('li'); li.textContent=text; bullets.appendChild(li); }
    }
    function refresh() {
        visible(brands,o=>o.dataset.type===types.value);
        visible(models,o=>o.dataset.type===types.value && o.dataset.brand===brands.value);
        const ids={type:types.value,brand:brands.value,model:models.value};
        const selected=select.dataset.selected||select.value;
        const allowed=models.value ? conditions.filter(c=>c.scope_mode==='global'||c.scopes.some(s=>ids[s.kind]===String(s.id))) : [];
        select.replaceChildren(new Option('Select condition',''));
        for (const c of allowed) select.add(new Option(c.name,String(c.id)));
        if (allowed.some(c=>String(c.id)===selected)) select.value=selected;
        select.dataset.selected='';
        help.textContent=!models.value?'Choose a device to see its conditions.':allowed.length?'':'This model has no active condition. Ask the shop owner to add one.';
        describe();
    }
    for (const el of [types,brands,models]) el.addEventListener('change',refresh);
    select.addEventListener('change',describe); refresh();
})();
</script>
