@if(\App\Services\CrmSuperAdminHandoff::allowed(request()))
    <h6>Owner only</h6>
    <a href="{{ route('crm.super-admin') }}">Super Admin</a>
@endif
