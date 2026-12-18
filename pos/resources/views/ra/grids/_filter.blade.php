<label>Brand<select name="brand" onchange="if(this.form.device)this.form.device.value='';this.form.submit()">@foreach($brands as $k => $n)<option value="{{ $k }}" @selected($k === $brandKey)>{{ $n }}</option>@endforeach</select></label>
@if($series->isNotEmpty())<label>Device<select name="device" onchange="this.form.submit()">@foreach($series as $k => $s)<option value="{{ $k }}" @selected($k === $seriesKey)>{{ $s['name'] }}</option>@endforeach</select></label>@endif
<label>Find a model<input name="q" value="{{ $q }}" placeholder="e.g. 15 Pro" aria-label="Find a model"></label>
