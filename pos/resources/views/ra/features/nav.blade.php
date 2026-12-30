@if(Route::has('ra.features.shop') && Route::has('ra.features.admin') && in_array(auth()->user()->ra_role, ['owner', 'super_admin'], true))
    <div class="nav-label">Workspace</div>
    <a href="{{ route(auth()->user()->ra_role === 'super_admin' ? 'ra.features.admin' : 'ra.features.shop') }}"
       class="nav-link {{ request()->routeIs('ra.features.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⚙</span> {{ \App\Support\RaPlugins::on(auth()->user()) ? 'Plugins' : 'Manage Features' }}</a>
    @if(\App\Services\RaPosUpdates::available() && !auth()->user()->ra_support_grant_id)
    <a href="{{ route(auth()->user()->ra_role === 'super_admin' ? 'ra.admin.pos-releases' : 'ra.pos-update') }}"
       class="nav-link {{ request()->routeIs('ra.pos-update*', 'ra.admin.pos-releases*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⟳</span> {{ auth()->user()->ra_role === 'super_admin' ? 'POS versions' : 'Update POS' }}</a>
    @endif
    @if(auth()->user()->ra_role === 'super_admin' && Route::has('ra.support_chat.index') && \App\Services\RaSupportChat::enabled())
    <a href="{{ route('ra.support_chat.index') }}" class="nav-link {{ request()->routeIs('ra.support_chat.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">💬</span> Support chats @if($waiting = \App\Services\RaSupportChat::waiting()) <strong>({{ $waiting }} new)</strong>@endif</a>
    @endif
@endif
@if(auth()->user()->ra_role !== 'owner' && \App\Services\RaPluginCards::on(auth()->user()))
    <div class="nav-label">Workspace</div>
    <a href="{{ route('ra.features.shop') }}" class="nav-link {{ request()->routeIs('ra.features.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⊞</span> Plugins</a>
@endif
