@extends('ra.layout')
@section('title','Repair catalogue and quotation requests')
@section('topbar','Repair catalogue')
@section('content')
<div class="pagehead"><div><h1>Repair catalogue</h1><p>{{ $shop->name }}</p></div>
<a class="btn light" href="{{ route('ra.catalog2.repairs') }}">Fixed repair prices</a></div>
@if(session('message'))<p class="notice">{{ session('message') }}</p>@endif
@if($errors->any())<p class="notice">{{ $errors->first() }}</p>@endif
<section class="card"><h2>Import repair menu</h2>
<form id="shop-repair-import" action="{{ route('ra.shop-quotes.preview',[],false) }}" method="post" enctype="multipart/form-data"
 data-apply="{{ route('ra.shop-quotes.apply',[],false) }}">@csrf
<label>Reviewed repair catalogue CSV <input name="sheet" type="file" accept=".csv,text/csv" required></label>
<label><input type="checkbox" name="publish_new_quotes" value="1"> Show newly imported quotation services on this shop’s website</label>
<label><input type="checkbox" name="publish_fixed" value="1"> Show new and existing matching fixed rates from this CSV on this shop’s website</label>
<button class="btn light" name="preview" type="submit">Preview import</button>
<button class="btn" name="apply" type="button" disabled>Apply preview</button>
<p id="shop-repair-result" role="status"></p></form>
</section>
<section class="card"><h2>Website visibility</h2>
<form method="get"><label>Find a model, brand or service <input name="q" value="{{ $term }}" maxlength="120"></label><button class="btn light">Search</button></form>
<h3>Models</h3><div class="scroll"><table><thead><tr><th>Model</th><th>Repair website</th></tr></thead><tbody>
@foreach($devices as $device)<tr><td>{{ $device->brand }} {{ $device->model }}</td><td>
<form method="post" action="{{ route('ra.shop-quotes.model',$device->id) }}">@csrf @method('PATCH')
<input type="hidden" name="visible" value="{{ isset($hidden[$device->id]) ? 1 : 0 }}"><button class="btn light">{{ isset($hidden[$device->id]) ? 'Allow published repairs' : 'Hide model from repair website' }}</button>
</form>
@if($device->active)<details><summary>Add quotation service</summary><form method="post" action="{{ route('ra.shop-quotes.add') }}">@csrf
<input type="hidden" name="device_id" value="{{ $device->id }}"><label>Service name <input required maxlength="160" name="service"></label>
<label><input type="checkbox" name="published" value="1"> Show “Ask for a quotation” on website</label>
<label><input type="checkbox" name="replace_web_fixed" value="1"> Use a quotation for this service online and keep its fixed counter price</label>
<button class="btn">Save quotation service</button></form></details>@endif
</td></tr>@endforeach</tbody></table></div>{{ $devices->links() }}
<h3>Quotation services</h3><div class="scroll"><table><thead><tr><th>Model</th><th>Service</th><th>Website</th></tr></thead><tbody>
@forelse($offers as $offer)<tr><td>{{ $offer->brand }} {{ $offer->model }}</td><td>{{ $offer->service }}</td><td>
<form method="post" action="{{ route('ra.shop-quotes.offer',$offer->id) }}">@csrf @method('PATCH')
<input type="hidden" name="published" value="{{ $offer->published ? 0 : 1 }}">
<button class="btn light">{{ $offer->published ? 'Hide service' : 'Show service' }}</button></form>
<details><summary>Delete unused service</summary><form method="post" action="{{ route('ra.shop-quotes.remove',$offer->id) }}">@csrf @method('DELETE')
<button class="btn light">Confirm removal of unused service</button></form></details></td></tr>
@empty<tr><td colspan="3">No matching quotation services.</td></tr>@endforelse</tbody></table></div>{{ $offers->links() }}
</section>
<section class="card"><h2>Customer quotation requests</h2><div class="scroll"><table><thead><tr><th>Received</th><th>Customer</th><th>Repair</th><th>Message</th></tr></thead><tbody>
@forelse($inbox as $entry)<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->customer_name }}<br>{{ $entry->customer_email }}</td><td>{{ $entry->brand }} {{ $entry->model }}<br>{{ $entry->service }}</td><td>{{ $entry->message }}</td></tr>
@empty<tr><td colspan="4">No quotation requests received.</td></tr>@endforelse</tbody></table></div>{{ $inbox->links() }}</section>
<script>
(() => {
    const form = document.getElementById('shop-repair-import');
    const button = form.elements.namedItem('apply');
    const status = document.getElementById('shop-repair-result');
    let token = '';
    let version = 0;
    form.addEventListener('change', () => { version++; token = ''; button.disabled = true; status.textContent = ''; });
    async function submit(apply) {
        if (!form.reportValidity() || (apply && !token)) return;
        const current = version;
        const data = new FormData(form);
        if (apply) data.set('token', token);
        button.disabled = true;
        form.elements.namedItem('preview').disabled = true;
        status.textContent = apply ? 'Applying the reviewed catalogue…' : 'Checking the source against this shop…';
        try {
            const response = await fetch(apply ? form.dataset.apply : form.action, {method:'POST', body:data, headers:{Accept:'application/json'}});
            const result = await response.json();
            if (version !== current) return;
            if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join(' ') : 'The import could not complete.');
            if (!apply) {
                token = result.token;
                button.disabled = false;
                const c = result.counts;
                status.textContent = result.destination + ' • New models ' + c.models + ' • New fixed rates ' + c.rates_created +
                    ' • Matching rates ' + c.rates_matched + ' • Source quotation rows ' + c.quote_rows + ' • Conflicting existing rates ' + c.rates_conflicting +
                    ' • Existing matching rates to publish ' + result.existing_matching_fixed_to_publish +
                    (result.review.length ? ' • Review: ' + result.review.slice(0,8).map(x => x.model+' / '+x.service+' ('+x.reason+')').join(', ') : '');
            } else {
                token = '';
                status.textContent = 'Saved to '+result.destination+'. New fixed rates '+result.counts.rates_created+
                    ', fixed rates published '+result.fixed_published+', new quotation services '+result.quotations.added+
                    ', matched quotations '+result.quotations.matched+', deferred quotations '+result.quotations.deferred+'. Refresh to view the catalogue.';
            }
        } catch (error) {
            token = '';
            status.textContent = error.message;
        } finally {
            form.elements.namedItem('preview').disabled = false;
        }
    }
    form.addEventListener('submit', e => {e.preventDefault(); submit(false);});
    button.addEventListener('click', () => submit(true));
})();
</script>
@endsection
