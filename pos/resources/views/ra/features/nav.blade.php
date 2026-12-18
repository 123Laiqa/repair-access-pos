@if(Route::has('ra.features.shop') && Route::has('ra.features.admin') && in_array(auth()->user()->ra_role, ['owner', 'super_admin'], true))
    <div class="nav-label">Workspace</div>
    <a href="{{ route(auth()->user()->ra_role === 'super_admin' ? 'ra.features.admin' : 'ra.features.shop') }}"
       class="nav-link {{ request()->routeIs('ra.features.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⚙</span> Manage Features</a>
    @if(\App\Services\RaPosUpdates::available() && !auth()->user()->ra_support_grant_id)
    <a href="{{ route(auth()->user()->ra_role === 'super_admin' ? 'ra.admin.pos-releases' : 'ra.pos-update') }}"
       class="nav-link {{ request()->routeIs('ra.pos-update*', 'ra.admin.pos-releases*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⟳</span> {{ auth()->user()->ra_role === 'super_admin' ? 'POS versions' : 'Update POS' }}</a>
    @endif
@endif
