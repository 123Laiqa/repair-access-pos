@extends('ra.layout')
@section('title','Super Admin')
@section('topbar','Platform command centre')
@section('content')
    <div class="pagehead">
        <div><div class="eyebrow">Repair Access · Super Admin</div><h1>Platform overview</h1><p class="sub">Manage shop onboarding, approvals and account status.</p></div>
        <div class="actions"><a class="btn light" href="{{ route('ra.master.manage') }}">Master catalogue &amp; gallery</a> <a class="btn light" href="{{ route('ra.admin.privacy_locks') }}">Privacy locks</a> @if(\App\Services\RaCommercialSettings::installed())<a class="btn light" href="{{ route('ra.admin.commercial') }}">Commercial settings</a>@endif @if(\App\Services\RaGoogleDrive::available())<a class="btn light" href="{{ route('ra.admin.google-drive') }}">Google Drive reports</a> @endif @if(\App\Services\RaPlatformAccounts::available())<a class="btn light" href="{{ route('ra.admin.platform-accounts') }}">Accounts and resell</a> @endif @if(\App\Services\RaDirectDebit::enabled())<a class="btn light" href="{{ route('ra.admin.direct-debit') }}">Direct Debit</a> @endif @if(config('ra_image_storage.enabled'))<a class="btn light" href="{{ route('ra.admin.image-storage') }}">Image storage</a> @endif @if(\App\Services\RaResearch::available())<a class="btn light" href="{{ route('ra.admin.research') }}">Research</a>@endif @if(\App\Services\RaLiveSupport::enabled()) <a class="btn light" href="{{ route('ra.admin.live_support') }}">Live support</a>@endif @if(\App\Services\RaBrowserAssist::available())<a class="btn light" href="{{ route('ra.admin.browser_assist') }}">Browser assist</a>@endif @if(\App\Services\AgentPro\AgentProSettings::ready())<a class="btn light" href="{{ route('ra.admin.agent-pro') }}">Repair Agent Pro</a>@endif @if(\App\Services\RaShopMove::enabled())<a class="btn light" href="{{ route('ra.admin.moves') }}">Shops moving over</a>@endif @if(\App\Services\RaWebsiteRenewal::installed())<a class="btn light" href="{{ route('ra.admin.website_renewals') }}">Website renewals</a>@endif @if(\App\Services\RaMfaDeferral::installed())<a class="btn light" href="{{ route('ra.admin.mfa_windows') }}">Authenticator setup window</a>@endif @if(\App\Services\RaCustomerHandover::enabled())<a class="btn light" href="{{ route('ra.customer_handover.index') }}">Deliver to customer</a>@endif <a href="#new-shop" class="btn">＋ Create shop</a></div>
    </div>
    <div class="grid">
        <div class="stat"><span class="stat-icon">▣</span><div class="label">Total shops</div><strong>{{ $totalShops }}</strong><span class="hint">Registered on platform</span></div>
        <div class="stat"><span class="stat-icon">◷</span><div class="label">Awaiting review</div><strong>{{ $counts['pending'] ?? 0 }}</strong><span class="hint">Applications to process</span></div>
        <div class="stat"><span class="stat-icon">✓</span><div class="label">Approved shops</div><strong>{{ $counts['approved'] ?? 0 }}</strong><span class="hint">Active platform tenants</span></div>
        <div class="stat"><span class="stat-icon">⌂</span><div class="label">Shop branches</div><strong>{{ $totalBranches }}</strong><span class="hint">{{ $totalAccounts }} active user records</span></div>
    </div>
    <div class="card" style="margin-top:23px">
        <div class="pagehead" style="margin:0 0 16px"><div><h2 style="margin-bottom:4px">Shop applications & accounts</h2><p class="tiny">Every status change is recorded in the audit log.</p></div></div>
        <form method="GET" action="{{ route('ra.admin') }}" class="form-grid" style="grid-template-columns:minmax(170px,1fr) minmax(140px,210px) auto;align-items:end;margin-bottom:16px">
            <div class="field" style="margin-bottom:0"><label for="q">Find a business</label><input id="q" name="q" value="{{ $q }}" placeholder="Shop name or contact email"></div>
            <div class="field" style="margin-bottom:0"><label for="status">Application status</label><select id="status" name="status"><option value="all">All statuses</option>@foreach(['pending','approved','rejected','suspended'] as $s)<option value="{{ $s }}" {{ $statusFilter === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>@endforeach</select></div>
            <button type="submit" class="btn" style="margin-bottom:0">Search & filter</button>
        </form>
        <div class="table-wrap"><table>
            <thead><tr><th>Shop</th><th>Contact</th><th>Branches / users</th><th>Status</th><th>Management</th></tr></thead>
            <tbody>
            @forelse($shops as $shop)
                <tr>
                    <td><div class="table-title">{{ $shop->name }}</div><div class="table-sub">Joined {{ $shop->created_at->format('d M Y') }} · ID {{ $shop->id }}</div></td>
                    <td>{{ $shop->contact_email }}<div class="table-sub">{{ $shop->phone ?: 'No phone added' }}</div></td>
                    <td><b>{{ $shop->branches_count }}</b> branches<div class="table-sub">{{ $shop->staff_count }} user accounts</div></td>
                    <td><span class="pill {{ $shop->status }}">{{ ucfirst($shop->status) }}</span></td>
                    <td style="min-width:250px">
                        <details class="details"><summary>Review status</summary>
                            <form method="POST" action="{{ route('ra.review',$shop) }}">
                                @csrf @method('PATCH')
                                <div class="field"><label>Set status</label><select name="status" required>@foreach(['pending','approved','rejected','suspended'] as $option)<option value="{{ $option }}" {{ $shop->status === $option ? 'selected' : '' }}>{{ ucfirst($option) }}</option>@endforeach</select></div>
                                <div class="field"><label>Review note (optional)</label><textarea name="note" maxlength="1000">{{ $shop->review_note }}</textarea></div>
                                <button type="submit" class="btn small">Save status</button>
                            </form>
                        </details>
                        <details class="details"><summary>Edit shop profile</summary>
                            <form method="POST" action="{{ route('ra.admin.shops.update',$shop) }}">
                                @csrf @method('PATCH')
                                <div class="field"><label>Business name</label><input name="name" value="{{ $shop->name }}" required maxlength="160"></div>
                                <div class="field"><label>Contact email</label><input type="email" name="contact_email" value="{{ $shop->contact_email }}" required></div>
                                <div class="field"><label>Phone</label><input name="phone" value="{{ $shop->phone }}"></div>
                                <button type="submit" class="btn small">Update profile</button>
                            </form>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><span class="empty-icon">⌕</span><b>No shops found</b><p>Try a different search or create your first shop.</p></div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div style="margin-top:16px">{{ $shops->links() }}</div>
    </div>
    <div class="card" style="margin-top:20px">
    <div class="eyebrow">Financial Test</div>
    <h2>Financial Test Applications</h2>
    <p class="muted">Review test shop applications separately from live shops.</p>
    <a href="{{ route('ra.admin.financial_test') }}" class="btn">
        View Financial Test Applications →
    </a>
</div>

<div class="two-col">
        <div class="card" id="new-shop"><div class="eyebrow">Manual onboarding</div><h2>Create a shop account</h2><p class="muted" style="margin-top:-8px">Use a temporary owner password, share it securely, and have the owner change it promptly.</p>
            <form method="POST" action="{{ route('ra.admin.shops.create') }}">
                @csrf
                <div class="form-grid">
                    <div class="field"><label>Shop name</label><input name="shop_name" value="{{ old('shop_name') }}" required maxlength="160"></div>
                    <div class="field"><label>Owner name</label><input name="owner_name" value="{{ old('owner_name') }}" required></div>
                    <div class="field"><label>Owner email</label><input name="email" type="email" value="{{ old('email') }}" required></div>
                    <div class="field"><label>Phone (optional)</label><input name="phone" value="{{ old('phone') }}"></div>
                    <div class="field"><label>Temporary password</label><input type="password" name="password" minlength="12" required autocomplete="new-password"></div>
                    <div class="field"><label>Confirm password</label><input type="password" name="password_confirmation" minlength="12" required autocomplete="new-password"></div>
                    <div class="field full"><label>Initial status</label><select name="status"><option value="pending">Pending review</option><option value="approved">Approved</option></select></div>
                </div>
                <button type="submit" class="btn">Create shop & owner →</button>
            </form>
        </div>
        <div class="card"><h2>Recent platform activity</h2><p class="tiny">Latest logged changes across the platform</p>
            @forelse($recentActions as $action)
                <div style="padding:12px 0;border-bottom:1px solid #edf2f8"><b style="font-size:13px">{{ str_replace(['.','_'],' ',ucfirst($action->action)) }}</b><div class="tiny">{{ $action->created_at }} · Shop #{{ $action->ra_shop_id ?? '—' }}</div></div>
            @empty
                <div class="empty"><b>No activity yet</b><p>Actions will appear as you manage shops.</p></div>
            @endforelse
        </div>
    </div>
@endsection
