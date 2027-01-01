<section class="card" style="max-width:740px">
    <h2>Ask Eva for a change</h2>
    <p>Offline trial with sample requests only. Type or use your keyboard’s dictation. Leave out contacts, credentials and financial details.</p>
    <form id="eva-request">
        <fieldset style="border:0;padding:0">
            <label>Request type
                <select name="category">
                    @foreach(\App\Http\Controllers\EvaServiceRequestController::TYPES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if(\App\Services\RaShopLayouts::canChoose(auth()->user()))
                <label>Optional POS layout proposal
                    <select name="layout">
                        <option value="">Keep current layout</option>
                        @foreach(\App\Services\RaShopLayouts::offered((int) auth()->user()->ra_shop_id, 'ra_layouts2.list') as $key)
                            <option value="{{ $key }}">{{ config("ra_layouts2.list.$key.name") }}</option>
                        @endforeach
                    </select>
                </label>
                <a href="{{ route('ra.layouts') }}">Review available layouts</a>
            @endif
            <label>What would you like to change?
                <textarea name="message" rows="3" maxlength="600" required></textarea>
            </label>
            <button class="btn" type="submit">Preview request</button>
        </fieldset>
    </form>
    <div id="eva-review" aria-live="polite" style="white-space:pre-wrap"></div>
    <button type="button" class="btn primary" id="eva-yes" hidden>Yes — Send for review</button>
    <button type="button" class="btn" id="eva-edit" hidden>Edit request</button>
    <p id="eva-feedback" role="status"></p>
    <div id="eva-receipts">
        @foreach($receipts as $receipt)
            <button class="btn" type="button" data-service="{{ $receipt->request_id }}">Check {{ $receipt->ref }}</button>
        @endforeach
    </div>
</section>
