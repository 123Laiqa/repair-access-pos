<form class="card ph-hide" method="get">
<input type="hidden" name="ranking" value="1">
<input type="hidden" name="form" value="customers">
<div class="ph-row">
<div class="field"><label for="rank-from">From</label><input id="rank-from" name="from" type="date" value="{{ $from }}"></div>
<div class="field"><label for="rank-to">To</label><input id="rank-to" name="to" type="date" value="{{ $to }}"></div>
@foreach(['months' => ['Duration', ['' => 'Custom dates', 3 => '3 months', 6 => '6 months', 12 => '12 months'], ''], 'limit' => ['Customers to show', [10 => 10, 25 => 25, 50 => 50, 100 => 100], 100], 'minimum' => ['Minimum revenue', [0 => '£0', 1000 => '£1,000', 5000 => '£5,000', 10000 => '£10,000'], 0]] as $key => [$label, $options, $default])
<div class="field"><label for="rank-{{ $key }}">{{ $label }}</label><select name="{{ $key }}" id="rank-{{ $key }}">
@foreach($options as $value => $text)
<option value="{{ $value }}" @selected((string) request($key, $default) === (string) $value)>{{ $text }}</option>
@endforeach
</select></div>
@endforeach
<div class="field"><label for="report-output">Output</label><select name="output" id="report-output"><option value="online">Online view</option><option value="pdf">PDF</option></select></div>
<button class="btn">Generate report</button>
<a href="{{ route('ra.phones.activity') }}">Other reports</a>
</div>
<p class="tiny">A duration counts back from the end date and overrides the start date.</p>
</form>
