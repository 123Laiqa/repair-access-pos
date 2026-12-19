<div class="form-grid">
<div class="field"><label for="promo-kind">Type *</label><select id="promo-kind" name="kind" required>@foreach($kinds as $k => $label)<option value="{{ $k }}" @selected(old('kind', $p->kind ?? 'promotion') === $k)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="promo-title">Name (for your records) *</label><input id="promo-title" name="title" maxlength="120" required value="{{ old('title', $p->title ?? '') }}"></div>
<div class="field full"><label for="promo-offer">Offer customers read *</label><textarea id="promo-offer" name="offer" maxlength="600" rows="3" required>{{ old('offer', $p->offer ?? '') }}</textarea><p class="tiny">One paragraph. WhatsApp templates can't contain new lines.</p></div>
<div class="field"><label for="promo-code">Discount code (for a discount)</label><input id="promo-code" name="discount_code" maxlength="40" value="{{ old('discount_code', $p->discount_code ?? '') }}"></div>
<div class="field"><label for="promo-giveaway">Giveaway (for a giveaway)</label><select id="promo-giveaway" name="ra_giveaway_id"><option value="">None</option>@foreach($giveaways as $g)<option value="{{ $g->id }}" @selected((string) old('ra_giveaway_id', $p->ra_giveaway_id ?? '') === (string) $g->id)>{{ $g->title }}</option>@endforeach</select></div>
</div>
