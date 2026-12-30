@if(auth()->user()->ra_role !== 'owner' && \App\Services\RaPluginCards::on(auth()->user()))
    <div class="nav-label">Workspace</div>
    <a href="{{ route('ra.features.shop') }}" class="nav-link {{ request()->routeIs('ra.features.*') ? 'active' : '' }}"><span aria-hidden="true" class="nav-icon">⊞</span> Plugins</a>
@endif
