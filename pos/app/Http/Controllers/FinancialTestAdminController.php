<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\FinancialTestApplications;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinancialTestAdminController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->ra_role === 'super_admin' &&
            $user->ra_status === 'active' &&
            !$user->trashed(),
            403
        );
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        return view('ra.financial-test-applications', [
            'applications' => FinancialTestApplications::applications(),
        ]);
    }

    public function review(Request $request, int $shopId)
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        FinancialTestApplications::reviewApplication(
            $shopId,
            $data['status'],
            (int) $request->user()->id,
            $data['note'] ?? null
        );

        return redirect()
            ->route('ra.admin.financial_test')
            ->with('message', 'Financial Test application reviewed.');
    }
}
