<form method="post" action="{{ route('ra.catalog-files.preview',$kind) }}">@csrf
<input type="hidden" name="token" value="{{ $mappingToken }}">
<div class="form-grid">
@foreach($fields as $field)
<div class="field"><label for="map-{{ $field }}">{{ ucfirst(str_replace('_',' ',$field)) }}</label>
<select id="map-{{ $field }}" name="map[{{ $field }}]"><option value="">Leave blank</option>
@foreach($columns as $index=>$column)
<option value="{{ $index }}" @selected(isset($map[$field]) && (int)$map[$field]===$index)>{{ $index+1 }} · {{ $column }}</option>
@endforeach
</select></div>
@endforeach
</div>
<button type="submit" class="btn">Preview changes</button>
</form>
