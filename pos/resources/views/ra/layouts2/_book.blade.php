{{-- The one-sheet booking form: search, pick, fill in the slip, book it in. $narrow = the panel beside the Work list; $after = where to go once booked. Same saving, checks and field names as the step by step page. --}}
@php
    $me = auth()->user(); $boss = in_array($me->ra_role, ['owner', 'manager'], true); $adds = in_array($me->ra_role, ['owner', 'manager', 'cashier'], true);
    $prefs = array_merge(['default_branch_id' => null, 'show_technician' => true, 'show_imei' => true, 'show_notes' => true], $preferences ?? []);
    $wanted = [(int) request('branch'), (int) $prefs['default_branch_id'], (int) \App\Support\RaActiveBranch::id($me)];
    $first = collect($wanted)->first(fn ($id) => $id && $branches->contains('id', $id)) ?? $branches->first()->id;
    $chosen = (string) old('branch_id', $first);
    $bookingInitialMode = (string) old('fulfilment_mode', ''); $bookingInitialTechnician = (string) old('assigned_to', '');
    $bookingTechnicians = collect($technicians)->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'branch_ids' => $t->branch_ids ?? []])->values();
    $sheet = ['after' => $after ?? null]; $asks = \App\Services\Marketing\Screens\JobChannels::asks((int) $me->ra_shop_id);
@endphp
<form method="POST" action="{{ route('ra.fast_repair.create') }}" id="booking" class="bk {{ $narrow ? 'bk-narrow' : '' }}" novalidate>
@csrf
<input type="hidden" name="counter_booking_key" value="{{ old('counter_booking_key', (string) \Illuminate\Support\Str::uuid()) }}"><input type="hidden" id="customer-id" name="customer_id" value="{{ old('customer_id') }}">
<div class="bk-ask">
@if($narrow)<label for="repair-search">Phone and fault</label>@else<h1><label for="repair-search">What are we fixing?</label></h1>@endif
<div class="bk-box">{!! \App\Support\RaLayoutLook::icon('find') !!}<input id="repair-search" type="search" maxlength="120" placeholder="Like iPhone 13 screen" autocomplete="off" aria-controls="repair-results" @unless($narrow) autofocus @endunless><button type="button" id="clear-search" class="bk-clear" aria-label="Clear" hidden>×</button>@unless($narrow)@include('ra.layouts2._say')@endunless</div></div>
<div class="bk-parts">
<p id="repair-choice-error" class="bk-bad" role="alert" hidden></p>
@if(collect($deviceModels)->isEmpty())
<div class="bk-setup" data-catalogue-empty><b>Set up your devices first.</b> @if($boss) Your shop has no device models yet. <a href="{{ route('ra.catalog2.library') }}">Add devices</a> and a repair price, and they appear here.@else Ask a manager or the owner to add devices and repair prices.@endif</div>
@endif
<div id="repair-results" class="bk-results" aria-label="Repairs to pick from" hidden></div>
<div id="bk-together" class="bk-more" hidden></div>
@if($adds)<button type="button" id="open-add" class="bk-link">Not in the list? Add a repair</button>@endif
</div>
<section class="bk-slip" aria-labelledby="bk-slip-title">
<h2 id="bk-slip-title" @class(['sr-only' => $narrow])>Repair slip</h2>
<div id="booking-errors" class="bk-bad" role="alert" tabindex="-1" hidden></div>
<div id="repair-prices" class="bk-lines"></div>
<div class="bk-grid">
<div class="bk-who"><label for="customer-name">Customer</label><input id="customer-name" name="customer_name" maxlength="160" autocomplete="off" value="{{ old('customer_name') }}" placeholder="Name or mobile" required aria-controls="customer-search-results"></div>
<div class="bk-tel"><label for="customer-phone">Mobile</label><input id="customer-phone" name="customer_phone" type="tel" maxlength="40" autocomplete="off" value="{{ old('customer_phone') }}"></div>
<div class="bk-wide bk-walk"><button type="button" class="bk-link" data-walk-in aria-pressed="false">Walk-in customer</button><span>No name needed</span></div>
<div class="bk-found bk-wide"><p id="customer-search-status" role="status" hidden></p><div id="customer-search-results" class="bk-people" hidden></div>
<div id="customer-matches" hidden><p id="customer-match-message"></p><div class="bk-people" id="customer-match-list"></div></div></div>
<div><label for="due-date">Ready by</label><input id="due-date" name="due_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('due_date') }}"></div>
<div><label for="due-time">Time</label><input id="due-time" name="due_time" type="time" value="{{ old('due_time') }}"></div>
@unless($narrow)
@if($prefs['show_technician'])<div class="bk-wide"><label for="technician">Technician</label><select id="technician" name="assigned_to"></select></div>@endif
@endunless
@if($prefs['show_notes'])<div class="bk-wide"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="{{ $narrow ? 1 : 2 }}" maxlength="3000" placeholder="Anything to remember">{{ old('notes') }}</textarea></div>@endif
@if($branches->count() > 1)<fieldset class="bk-wide bk-branch"><legend>Branch</legend>@foreach($branches as $b)<label><input type="radio" name="branch_id" value="{{ $b->id }}" data-branch-name="{{ $b->name }}" @checked($chosen === (string) $b->id)><span>{{ $b->name }}</span></label>@endforeach</fieldset>
@else<input type="radio" name="branch_id" value="{{ $branches->first()->id }}" data-branch-name="{{ $branches->first()->name }}" checked hidden>@endif
</div>
<details class="bk-extra" @if(old('customer_email') || old('imei_serial')) open @endif><summary>{{ $narrow ? 'Technician, email, IMEI and more' : 'Email, IMEI and how it comes in' }}</summary><div class="bk-grid">
<div class="bk-wide"><label for="customer-email">Email</label><input id="customer-email" name="customer_email" type="email" maxlength="254" autocomplete="off" value="{{ old('customer_email') }}"></div>
<div class="bk-wide" id="mail-options" hidden><label class="bk-tick"><input type="checkbox" id="booking-receipt" name="booking_email_receipt" value="1" @checked((bool) old('booking_email_receipt', $receiptDefault ?? false))> Email a booking confirmation</label><label class="bk-tick"><input type="checkbox" id="booking-status-email" name="repair_status_consent" value="1"> Customer agrees to repair status emails</label></div>
@if($narrow)
@if($prefs['show_technician'])<div class="bk-wide"><label for="technician">Technician</label><select id="technician" name="assigned_to"></select></div>@endif
@endif
@if($prefs['show_imei'])<div class="bk-wide"><label for="imei">IMEI or serial number</label><input data-camera-scan id="imei" name="imei_serial" maxlength="120" autocomplete="off" value="{{ old('imei_serial') }}" aria-describedby="imei-why"><p id="imei-why" class="muted" style="margin:4px 0 0">Dial *#06# to see it. It keeps this repair in the phone's history.</p></div>@endif
<div class="bk-wide"><label for="repair-mode">How it comes in</label><select id="repair-mode" name="fulfilment_mode" required></select><p id="method-error" class="bk-bad" hidden>No repair method is on for this branch. Pick another branch or ask a manager.</p></div>
</div></details>
@if(\App\Services\RaCustomerRecords::counterOptInEnabled())<label class="bk-tick" id="rb-marketing-optin"><input type="checkbox" name="marketing_opt_in" value="1"> {{ config('ra_marketing_consent.wording') }}</label>@endif
@if($asks)<div class="bk-asks">@include('ra.marketing.screens._question')</div>@endif
@if($prefs['show_imei'])@include('ra.operations._imei_nudge')@endif
<div class="bk-total"><span>Total</span><strong id="summary-total">£0.00</strong><button type="submit" id="book-btn">Book it in</button></div>
</section>
<div id="booking-live" class="sr-only" aria-live="polite" aria-atomic="true"></div>
<noscript><p class="bk-bad">Turn on JavaScript to search repairs and book.</p></noscript>
</form>
@if($adds)
<dialog id="add-repair-dialog" class="bk-dialog" aria-labelledby="add-repair-title"><header><h2 id="add-repair-title">Add a repair to your price list</h2><button type="button" id="close-add" aria-label="Close">×</button></header>
<div class="bk-grid">
<div><label for="add-type">Device type</label><select id="add-type"></select></div><div><label for="add-brand">Brand</label><select id="add-brand"></select></div>
<div><label for="add-model">Model</label><select id="add-model"></select></div><div><label for="add-repair-type">Repair</label><select id="add-repair-type"></select></div>
<div class="bk-wide"><label for="add-price">Your price (£)</label><input id="add-price" inputmode="decimal" maxlength="11" placeholder="45.00"></div></div>
<p id="add-error" class="bk-bad" role="alert" hidden></p><footer><button type="button" id="cancel-add">Cancel</button><button type="button" id="save-add">Save &amp; add repair</button></footer></dialog>
@endif
@include('ra.operations._booking_script')
