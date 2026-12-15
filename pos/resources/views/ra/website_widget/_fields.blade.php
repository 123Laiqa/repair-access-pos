<div class="field"><label>Name (only you see it)</label><input name="name" required maxlength="80" value="{{ old('name', $w->name ?? 'Main website') }}"></div>
<div class="field"><label>Website addresses it may appear on, one per line</label>
<textarea name="allowed_origins" rows="2" required placeholder="https://www.yourshop.co.uk">{{ old('allowed_origins', $w ? implode("\n", $w->origins) : '') }}</textarea>
<small>Other websites can't show your form.</small></div>
<div class="field"><label>Branch</label><select name="ra_branch_id"><option value="">Let the customer choose</option>
@foreach($branches as $b)<option value="{{ $b->id }}" @selected(($w->ra_branch_id ?? null) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<label class="check-row"><input type="hidden" name="booking_enabled" value="0"><input type="checkbox" name="booking_enabled" value="1" @checked($w ? $w->booking_enabled : true)> Booking form</label>
<label class="check-row"><input type="hidden" name="tracker_enabled" value="0"><input type="checkbox" name="tracker_enabled" value="1" @checked($w ? $w->tracker_enabled : true)> Repair tracker (customer enters the reference and their phone number)</label>
<div class="field"><label>Button colour</label><input type="color" name="accent" value="{{ $w->accent ?? '#1849a9' }}"></div>
