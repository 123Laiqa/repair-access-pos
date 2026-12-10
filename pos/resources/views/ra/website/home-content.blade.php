@extends('ra.layout')
@section('title', 'Homepage and repair options')
@section('topbar', 'Homepage and repair options')
@section('content')
<style>
.hc-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 16px}
.hc-tabs a{padding:8px 14px;border-radius:999px;border:1px solid #d8dde6;text-decoration:none;color:inherit}
.hc-tabs a[aria-current=page]{background:#1f3b63;color:#fff;border-color:#1f3b63}
.hc-slide{border:1px solid #e3e7ee;border-radius:10px;padding:12px;margin:0 0 12px}
.hc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px}
.hc-grid label{display:block;font-weight:600;font-size:.9em;margin-bottom:4px}
.hc-grid input,.hc-grid select,.hc-grid textarea{width:100%;box-sizing:border-box}
.hc-table{width:100%;border-collapse:collapse}
.hc-table th,.hc-table td{text-align:left;padding:6px;border-bottom:1px solid #eef0f4;vertical-align:top}
.hc-table input[type=text],.hc-table input:not([type]){width:100%;box-sizing:border-box}
.hc-note{color:#5a6475;font-size:.92em}
.hc-check{display:inline-flex;gap:8px;align-items:center;font-weight:600;margin:0 0 8px}
.hc-check input[type=checkbox],.hc-table input[type=checkbox]{width:18px;height:18px;min-height:0;padding:0;margin:0;flex:0 0 18px}
</style>
<h1>Homepage and repair options</h1>
<p class="sub">Choose what customers see at the top of each website page, which sections appear and in what order, and how your repair options are described.</p>
@if($previewUrl)
<p class="notice" role="status">Staging preview: <a href="{{ $previewUrl }}" target="_blank" rel="noopener" id="storefront-preview-link">open your website preview</a> (test data only, not indexed by search engines).</p>
@endif

<nav class="hc-tabs" aria-label="Pages">
    @if($homeOn)
        @foreach(\App\Services\RaWebsiteHome::CHANNELS as $key => $label)
            <a href="{{ route('ra.website.home-content', ['page' => $key]) }}" @if($page === $key) aria-current="page" @endif>{{ $label }} page</a>
        @endforeach
    @endif
    <a href="{{ route('ra.website.home-content', ['page' => 'repair_options']) }}" @if($page === 'repair_options' || !$homeOn) aria-current="page" @endif>Repair options</a>
</nav>

@if($page !== 'repair_options' && $homeOn)
@php($s = $state[$page])
@php($max = (int) config('ra_website_home.max_slides', 6))
<form method="POST" action="{{ route('ra.website.home-content.channel', $page) }}" id="home-channel-form">
    @csrf @method('PUT')
    <input type="hidden" name="revision" value="{{ $s['revision'] }}">
    <section class="card">
        <h2>Slides at the top of the {{ strtolower(\App\Services\RaWebsiteHome::CHANNELS[$page]) }} page</h2>
        <p class="hc-note">Up to {{ $max }} slides. Leave a slide completely empty to remove it. @if(!$s['saved'])Until you save, your website shows its standard slides.@endif</p>
        @for($i = 0; $i < $max; $i++)
            @php($sl = old("slides.$i", $s['slides'][$i] ?? []))
            <fieldset class="hc-slide">
                <legend>Slide {{ $i + 1 }}</legend>
                <label class="hc-check"><input type="checkbox" name="slides[{{ $i }}][enabled]" value="1" @checked(!empty($sl['enabled']) || !$sl)> Show this slide</label>
                <div class="hc-grid">
                    <div><label for="s{{ $i }}-eyebrow">Small heading</label><input id="s{{ $i }}-eyebrow" name="slides[{{ $i }}][eyebrow]" maxlength="100" value="{{ $sl['eyebrow'] ?? '' }}"></div>
                    <div><label for="s{{ $i }}-title">Heading</label><input id="s{{ $i }}-title" name="slides[{{ $i }}][title]" maxlength="140" value="{{ $sl['title'] ?? '' }}"></div>
                    <div><label for="s{{ $i }}-button">Button text</label><input id="s{{ $i }}-button" name="slides[{{ $i }}][button]" maxlength="50" value="{{ $sl['button'] ?? '' }}"></div>
                    <div><label for="s{{ $i }}-target">Button opens</label>
                        <select id="s{{ $i }}-target" name="slides[{{ $i }}][cta_target]">
                            @foreach(\App\Services\RaWebsiteHome::CTA_TARGETS as $k => $label)
                                <option value="{{ $k }}" @selected(($sl['cta_target'] ?? $sl['ctaTarget'] ?? $page) === $k)>{{ $label }}</option>
                            @endforeach
                        </select></div>
                    <div><label for="s{{ $i }}-method">Repair option (when the button opens a repair option)</label>
                        <select id="s{{ $i }}-method" name="slides[{{ $i }}][method]">
                            <option value="">Not used</option>
                            @foreach(\App\Services\RaWebsiteHome::REPAIR_METHODS as $k => $m)
                                <option value="{{ $k }}" @selected(($sl['method'] ?? '') === $k)>{{ \App\Services\RaWebsiteHome::METHOD_LABELS[$m] }}</option>
                            @endforeach
                        </select></div>
                    <div><label for="s{{ $i }}-image">Image address</label><input id="s{{ $i }}-image" name="slides[{{ $i }}][image]" maxlength="500" value="{{ $sl['image'] ?? '' }}" placeholder="https://… or /uploads/…"></div>
                    <div><label for="s{{ $i }}-alt">Image description</label><input id="s{{ $i }}-alt" name="slides[{{ $i }}][alt]" maxlength="180" value="{{ $sl['alt'] ?? '' }}"></div>
                </div>
                <div class="hc-grid" style="margin-top:8px"><div><label for="s{{ $i }}-copy">Text</label><textarea id="s{{ $i }}-copy" name="slides[{{ $i }}][copy]" maxlength="280" rows="2">{{ $sl['copy'] ?? '' }}</textarea></div></div>
            </fieldset>
        @endfor
    </section>
    <section class="card">
        <h2>Page sections</h2>
        <p class="hc-note">Switch sections on or off, rename them and choose their order (1 is first). Leave the title empty to use the standard one.</p>
        <table class="hc-table">
            <thead><tr><th>Show</th><th>Section</th><th>Title on the website</th><th>Position</th></tr></thead>
            <tbody>
            @foreach($s['sections'] as $sec)
                <tr>
                    <td><input type="checkbox" aria-label="Show {{ $sec['default_title'] }}" name="sections[{{ $sec['id'] }}][enabled]" value="1" @checked($sec['enabled'])></td>
                    <td>{{ $sec['default_title'] }}</td>
                    <td><input aria-label="Title for {{ $sec['default_title'] }}" name="sections[{{ $sec['id'] }}][title]" maxlength="80" value="{{ $sec['title'] }}" placeholder="{{ $sec['default_title'] }}"></td>
                    <td><select aria-label="Position of {{ $sec['default_title'] }}" name="sections[{{ $sec['id'] }}][position]">
                        @foreach($s['sections'] as $j => $_)<option value="{{ $j + 1 }}" @selected($sec['position'] === $j + 1)>{{ $j + 1 }}</option>@endforeach
                    </select></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
    <p><button class="btn">Save {{ strtolower(\App\Services\RaWebsiteHome::CHANNELS[$page]) }} page</button></p>
</form>
@else
    @if(!$repairOn)
        <p class="notice">Repair options for your website are not switched on yet.</p>
    @else
    <form method="POST" action="{{ route('ra.website.home-content.repair') }}" id="repair-options-form">
        @csrf @method('PUT')
        <section class="card">
            <h2>Repair options customers can choose</h2>
            <p class="hc-note">Which options are offered and what they cost are set in <a href="{{ route('ra.website.settings.services') }}">Services &amp; charges</a>. Here you choose how each option is described on your website.</p>
            <table class="hc-table">
                <thead><tr><th>Option</th><th>Status</th><th>Title</th><th>Description</th><th>Typical time</th></tr></thead>
                <tbody>
                @foreach($methodText as $m => $t)
                    <tr>
                        <td><strong>{{ $t['label'] }}</strong></td>
                        <td>{{ !empty($methods[$m]['enabled']) ? 'Offered' : 'Not offered' }}@if(!empty($methods[$m]['enabled']) && $m !== 'in_store')<br><span class="hc-note">{{ !empty($methods[$m]['charge_enabled']) ? 'Customer pays the charge' : 'Free for the customer' }}</span>@endif</td>
                        <td><input aria-label="{{ $t['label'] }} title" name="methods[{{ $m }}][title]" maxlength="80" value="{{ old("methods.$m.title", $t['title']) }}" placeholder="{{ $t['label'] }}"></td>
                        <td><input aria-label="{{ $t['label'] }} description" name="methods[{{ $m }}][description]" maxlength="240" value="{{ old("methods.$m.description", $t['description']) }}"></td>
                        <td><input aria-label="{{ $t['label'] }} typical time" name="methods[{{ $m }}][eta]" maxlength="80" value="{{ old("methods.$m.eta", $t['eta']) }}" placeholder="e.g. 3–5 working days"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="hc-note">Instant courier pickup is not offered yet: no courier provider has been approved.</p>
        </section>
        @foreach(['collect_my_device' => 'Collect & return areas', 'fix_at_my_address' => 'Repair at your address areas'] as $type => $heading)
        <section class="card">
            <h2>{{ $heading }}</h2>
            @if(!$coverage[$type])
                <p class="hc-note">No priced areas yet. Add postcode or town prices in <a href="{{ route('ra.website.settings.services') }}">Services &amp; charges</a>.</p>
            @else
            <p class="hc-note">Group your priced areas under names customers recognise. Map points are optional; enter both latitude and longitude, or neither.</p>
            <table class="hc-table">
                <thead><tr><th>Priced area</th><th>Charge</th><th>Area name</th><th>Town</th><th>Latitude</th><th>Longitude</th></tr></thead>
                <tbody>
                @foreach($coverage[$type] as $row)
                    @php($n = "coverage[{$row['kind']}][{$row['id']}]")
                    <tr>
                        <td>{{ $row['kind'] === 'postcode' ? 'Postcode '.$row['key'] : 'Town '.$row['key'] }}</td>
                        <td>£{{ number_format($row['price_pence'] / 100, 2) }}</td>
                        <td><input aria-label="Area name for {{ $row['key'] }}" name="{{ $n }}[area]" maxlength="80" value="{{ $row['area'] }}"></td>
                        <td>@if($row['kind'] === 'postcode')<input aria-label="Town for {{ $row['key'] }}" name="{{ $n }}[town]" maxlength="80" value="{{ $row['town'] }}">@else{{ $row['key'] }}@endif</td>
                        <td><input aria-label="Latitude for {{ $row['key'] }}" name="{{ $n }}[lat]" inputmode="decimal" value="{{ $row['lat'] }}"></td>
                        <td><input aria-label="Longitude for {{ $row['key'] }}" name="{{ $n }}[lng]" inputmode="decimal" value="{{ $row['lng'] }}"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </section>
        @endforeach
        <p><button class="btn">Save repair options</button></p>
    </form>

    <form method="POST" action="{{ route('ra.website.home-content.klarna') }}" id="repair-klarna-form">
        @csrf @method('PUT')
        <section class="card">
            <h2>Klarna for repairs</h2>
            <p id="klarna-status"><strong>{{ $klarnaBlocker ? 'Not shown to customers.' : 'Shown to customers.' }}</strong> @if($klarnaBlocker){{ $klarnaBlocker }}@endif</p>
            <label class="hc-check"><input type="checkbox" name="klarna[enabled]" value="1" @checked($klarna['enabled'])> Offer Klarna for repairs when it becomes available</label>
            <div class="hc-grid" style="margin-top:8px">
                <div><label for="k-plan">Plan</label><select id="k-plan" name="klarna[plan]">@foreach(\App\Services\RaWebsiteHome::PAYMENT_PLANS as $k => $label)<option value="{{ $k }}" @selected($klarna['plan'] === $k)>{{ $label }}</option>@endforeach</select></div>
                <div><label for="k-title">Title</label><input id="k-title" name="klarna[title]" maxlength="80" value="{{ $klarna['title'] }}" placeholder="Pay in 3 with Klarna"></div>
                <div><label for="k-min">Minimum repair (£)</label><input id="k-min" name="klarna[min]" inputmode="decimal" value="{{ number_format($klarna['min_pence'] / 100, 2, '.', '') }}"></div>
                <div><label for="k-max">Maximum repair (£, optional)</label><input id="k-max" name="klarna[max]" inputmode="decimal" value="{{ $klarna['max_pence'] !== null ? number_format($klarna['max_pence'] / 100, 2, '.', '') : '' }}"></div>
            </div>
            <div class="hc-grid" style="margin-top:8px">
                <div><label for="k-desc">Description</label><textarea id="k-desc" name="klarna[description]" maxlength="240" rows="2">{{ $klarna['description'] }}</textarea></div>
                <div><label for="k-elig">Eligibility and disclosure text (required to switch on)</label><textarea id="k-elig" name="klarna[eligibility]" maxlength="300" rows="2">{{ $klarna['eligibility'] }}</textarea></div>
            </div>
            <p><button class="btn light">Save Klarna terms</button></p>
        </section>
    </form>
    @endif
@endif
@endsection
