{{-- The business behind Repair Access, from Super Admin → Company & legal details. Empty details show a neutral placeholder; an empty ICO or phone row is left out. --}}
@php($ph = '<span class="ph">To be added</span>')
<div class="co" id="company-details">
    <dl>
        <dt>Company</dt><dd>{!! $company['legal_name'] !== '' ? e($company['legal_name']) : $ph !!}</dd>
        <dt>Registered address</dt><dd>{!! $company['registered_address'] !== '' ? nl2br(e($company['registered_address'])) : $ph !!}</dd>
        <dt>Company number</dt><dd>{!! $company['company_number'] !== '' ? e($company['company_number']).' (registered in England and Wales)' : $ph !!}</dd>
        @if($company['ico_number'] !== '')<dt>ICO registration</dt><dd>{{ $company['ico_number'] }}</dd>@endif
        <dt>Email</dt><dd>{!! $company['contact_email'] !== '' ? '<a href="mailto:'.e($company['contact_email']).'">'.e($company['contact_email']).'</a>' : $ph !!}</dd>
        @if($company['contact_phone'] !== '')<dt>Phone</dt><dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $company['contact_phone']) }}">{{ $company['contact_phone'] }}</a></dd>@endif
    </dl>
</div>
