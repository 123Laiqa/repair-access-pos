<div class="form-grid">
 <div class="field"><label>Business / workshop name *</label><input name="business_name" required maxlength="160" value="{{ old('business_name', $defaults['business_name'] ?? '') }}"></div>
 <div class="field"><label>Contact person *</label><input name="contact_name" required maxlength="120" value="{{ old('contact_name', $defaults['contact_name'] ?? '') }}"></div>
 <div class="field"><label>Contact email *</label><input type="email" name="contact_email" required value="{{ old('contact_email', $defaults['contact_email'] ?? '') }}"></div>
 <div class="field"><label>Contact telephone *</label><input name="contact_phone" required value="{{ old('contact_phone', $defaults['contact_phone'] ?? '') }}"></div>
 <div class="field full"><label>Physical workshop address *</label><input name="workshop_address" required maxlength="255" value="{{ old('workshop_address') }}"></div>
 <div class="field"><label>City / town *</label><input name="city" required value="{{ old('city') }}"></div>
 <div class="field"><label>UK postcode *</label><input name="postcode" required maxlength="15" value="{{ old('postcode') }}"></div>
 <div class="field full"><label>Repairs offered / device specialisms *</label><textarea name="specialisms" required minlength="10" maxlength="2000" placeholder="e.g. board-level repair, screen, battery, iPhone, Samsung">{{ old('specialisms') }}</textarea></div>
 <div class="field full"><label>Workshop verification details *</label><textarea name="verification_details" required minlength="10" maxlength="2000" placeholder="Registration/trading details and how Super Admin can verify the physical workshop">{{ old('verification_details') }}</textarea><span class="field-help">Do not include identity documents, passwords or payment details here. Verification evidence is reviewed separately.</span></div>
 <div class="field full"><label>Workmanship warranty / quality policy (optional)</label><textarea name="warranty_policy" maxlength="2000">{{ old('warranty_policy') }}</textarea></div>
</div>