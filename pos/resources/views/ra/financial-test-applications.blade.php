@extends('ra.layout')
@section('title','Financial Test Applications')
@section('topbar','Financial Test Applications')

@section('content')
<div class="pagehead">
    <div>
        <div class="eyebrow">Repair Access · Super Admin</div>
        <h1>Financial Test Applications</h1>
        <p class="sub">Review test shops separately from live shops.</p>
    </div>
    <div class="actions">
        <a href="{{ route('ra.admin') }}" class="btn">← Back to Super Admin</a>
    </div>
</div>

<div class="card">
    <h2>Shop applications</h2>
    <p class="tiny">These records belong to the isolated Financial Test database.</p>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Shop</th>
                    <th>Email</th>
                    <th>Status</th>
                    <th>Review</th>
                </tr>
            </thead>
            <tbody>
                @forelse($applications as $shop)
                    <tr>
                        <td>
                            <div class="table-title">{{ $shop->name }}</div>
                            <div class="table-sub">Test shop #{{ $shop->id }}</div>
                        </td>
                        <td>{{ $shop->contact_email }}</td>
                        <td>
                            <span class="pill {{ $shop->status }}">
                                {{ ucfirst($shop->status) }}
                            </span>
                        </td>
                        <td>
                            @if($shop->status === 'pending')
                                <form method="POST"
                                      action="{{ route('ra.admin.financial_test.review', $shop->id) }}">
                                    @csrf
                                    @method('PATCH')

                                    <div class="field">
                                        <label>Decision</label>
                                        <select name="status" required>
                                            <option value="approved">Approve</option>
                                            <option value="rejected">Reject</option>
                                        </select>
                                    </div>

                                    <div class="field">
                                        <label>Review note (optional)</label>
                                        <textarea name="note" maxlength="1000"></textarea>
                                    </div>

                                    <button type="submit" class="btn small">
                                        Save decision
                                    </button>
                                </form>
                            @else
                                <span class="tiny">Already reviewed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">No Financial Test applications found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
