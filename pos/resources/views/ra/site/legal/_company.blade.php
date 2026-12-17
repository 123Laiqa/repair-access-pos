{{-- The business behind Repair Access, from Super Admin → Company & legal details. Empty details show a neutral placeholder. --}}
@php($ph = '<span class="ph">To be added</span>')
<div class="co" id="company-details">
    <dl>
        <dt>Company</dt><dd>{!! $company['legal_name'] !== '' ? e($company['legal_name']) : $ph !!}</dd>
        <dt>Registered address</dt><dd>{!! $company['registered_address'] !== '' ? nl2br(e($company['registered_address'])) : $ph !!}</dd>
        <dt>Company number</dt><dd>{!! $company['company_number'] !== '' ? e($company['company_number']).' (registered in England and Wales)' : $ph !!}</dd>
        <dt>ICO registration</dt><dd>{!! $company['ico_number'] !== '' ? e($company['ico_number']) : $ph !!}</dd>
        <dt>Email</dt><dd>{!! $company['contact_email'] !== '' ? '<a href="mailto:'.e($company['contact_email']).'">'.e($company['contact_email']).'</a>' : $ph !!}</dd>
        <dt>Phone</dt><dd>{!! $company['contact_phone'] !== '' ? '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $company['contact_phone'])).'">'.e($company['contact_phone']).'</a>' : $ph !!}</dd>
    </dl>
</div>
