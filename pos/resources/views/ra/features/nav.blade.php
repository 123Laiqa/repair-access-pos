@if(Route::has('ra.features.shop') && Route::has('ra.features.admin') && in_array(auth()->user()->ra_role, ['owner', 'super_admin'], true))
    <div class="nav-label">Workspace</div>
    <a href="{{ route(auth()->user()->ra_role === 'super_admin' ? 'ra.features.admin' : 'ra.features.shop') }}"
       class="nav-link {{ request()->routeIs('ra.features.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⚙</span> Manage Features</a>
@endif
