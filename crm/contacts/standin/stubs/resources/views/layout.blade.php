<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Office') · Soft Access CRM</title>
<link rel="stylesheet" href="{{ asset('css/crm.css') }}">
</head>
<body>
@php($u = auth()->user())
<div class="shell">
  <nav class="side" aria-label="Main">
    <div class="brand"><span>S</span> Soft Access <label for="nav-toggle" class="nav-btn">Menu</label></div>
    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Show menu">
    <div class="nav-links">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}">My workspace</a>
    @if(\App\Services\FreeChat::enabled())<a href="{{ route('chat') }}" class="{{ request()->routeIs('chat') ? 'on' : '' }}">CRM assistant</a>@endif
    @if($u->can_('leads.create') || $u->can_('leads.work') || $u->can_('leads.view_all'))
    <h6>Sales</h6>
    <a href="{{ route('leads.index') }}" class="{{ request()->routeIs('leads.*') ? 'on' : '' }}">Leads</a>
    <a href="{{ route('leads.index', ['view' => 'callbacks']) }}">Callbacks due</a>
    @endif
    <h6>Clients</h6>
    <a href="{{ route('clients.index') }}" class="{{ request()->routeIs('clients.*') ? 'on' : '' }}">Clients</a>
    <a href="{{ route('onboarding.index') }}" class="{{ request()->routeIs('onboarding.*') ? 'on' : '' }}">Onboarding</a>
    <h6>Delivery</h6>
    @if($u->can_('tips.manage'))<a href="{{ route('tips.index') }}" class="{{ request()->routeIs('tips.*') ? 'on' : '' }}">Daily tips</a>@endif
    <a href="{{ route('work.index') }}" class="{{ request()->routeIs('work.*') ? 'on' : '' }}">Recurring work</a>
    <a href="{{ route('delivery.index') }}" class="{{ request()->routeIs('delivery.*') ? 'on' : '' }}">Deliverables</a>
    <a href="{{ route('growth.index') }}" class="{{ request()->routeIs('growth.*') ? 'on' : '' }}">Ads, SEO &amp; social</a>
    @if($u->can_('releases.work') || $u->can_('releases.qa') || $u->can_('releases.approve') || $u->can_('product.backlog'))<a href="{{ route('releases.index') }}" class="{{ request()->routeIs('releases.*') ? 'on' : '' }}">Releases</a>@endif
    <h6>Support</h6>
    <a href="{{ route('tickets.index', ['view' => 'mine']) }}" class="{{ request('view') === 'mine' ? 'on' : '' }}">My tickets</a>
    <a href="{{ route('tickets.index') }}" class="{{ request()->routeIs('tickets.index') && request('view') !== 'mine' ? 'on' : '' }}">All tickets</a>
    <a href="{{ route('tickets.create') }}">New ticket</a>
    <a href="{{ route('renewals.index') }}" class="{{ request()->routeIs('renewals.*') ? 'on' : '' }}">Renewals</a>
    <h6>Office</h6>
    @if($u->can_('finance.view') || $u->can_('finance.manage') || $u->can_('finance.authorise'))<a href="{{ route('finance.index') }}" class="{{ request()->routeIs('finance.*') ? 'on' : '' }}">Finance</a>@endif
    <a href="{{ route('hr.index') }}" class="{{ request()->routeIs('hr.*') ? 'on' : '' }}">People &amp; leave</a>
    @if($u->can_('reports.view'))<a href="{{ route('reports.index') }}" class="{{ request()->routeIs('reports.*') ? 'on' : '' }}">Reports</a>@endif
    @if($u->can_('admin.users') || $u->can_('admin.integrations') || $u->can_('admin.audit') || $u->can_('admin.payments') || $u->can_('admin.google_ads'))
      <h6>Administration</h6>
      @if($u->can_('admin.users'))<a href="{{ route('admin.users') }}" class="{{ request()->routeIs('admin.users') ? 'on' : '' }}">Staff &amp; roles</a>@endif
      @if($u->can_('admin.integrations'))<a href="{{ route('admin.integrations') }}" class="{{ request()->routeIs('admin.integrations') ? 'on' : '' }}">POS connections</a>@endif
      @if($u->can_('admin.payments'))<a href="{{ route('admin.payments') }}" class="{{ request()->routeIs('admin.payments') ? 'on' : '' }}">Card payments</a>@endif
      @if($u->can_('admin.google_ads'))<a href="{{ route('admin.google_ads') }}" class="{{ request()->routeIs('admin.google_ads') ? 'on' : '' }}">Google Ads</a>@endif
      @if($u->can_('admin.users'))<a href="{{ route('sounds.admin') }}" class="">Sound alerts</a>@endif
      @if($u->can_('admin.users'))<a href="{{ route('admin.features') }}" class="{{ request()->routeIs('admin.features') ? 'on' : '' }}">Feature switches</a>@endif
      @if($u->can_('admin.audit'))<a href="{{ route('admin.audit') }}" class="{{ request()->routeIs('admin.audit') ? 'on' : '' }}">Audit log</a>@endif
    @endif
    </div>
    <div class="me">
      <div style="color:#fff">{{ $u->name }}</div>
      <div>{{ collect($u->roles())->map(fn ($r) => config('crm.roles')[$r][0] ?? $r)->implode(', ') ?: 'No role' }}</div>
      <div style="margin-top:6px"><a href="{{ route('security') }}" style="padding:0;display:inline;color:#93c5fd">Sign-in security</a></div>
      <form method="post" action="{{ route('logout') }}" style="margin-top:8px">@csrf<button class="btn ghost sm">Sign out</button></form>
    </div>
  </nav>
  <main>
    @if(session('ok'))<div class="flash" role="status">{{ session('ok') }}</div>@endif
    @if(session('error'))<div class="errors" role="alert"><div>{{ session('error') }}</div></div>@endif
    @if($errors->any())<div class="errors" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @yield('content')
  </main>
</div>
</body>
</html>
