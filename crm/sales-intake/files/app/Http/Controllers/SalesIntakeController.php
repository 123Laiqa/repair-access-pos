<?php

namespace App\Http\Controllers;

use App\Models\PosInstallation;
use App\Services\SalesIntake;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Validator};

final class SalesIntakeController extends Controller
{
    public function receive(Request $r)
    {
        abort_unless(config('crm_sales_intake.enabled'), 404);
        $key = (string) $r->header('X-RA-Installation');
        abort_unless($key !== '' && $key === config('crm_sales_intake.installation'), 401);
        $inst = PosInstallation::where('active', true)->where('key', $key)->first();
        $ts = (string) $r->header('X-RA-Timestamp');
        $body = $r->getContent();
        abort_unless($inst && $inst->shared_secret && ctype_digit($ts) && abs(time() - (int) $ts) <= 300 && strlen($body) < 10000, 401);
        $base = $ts."\nPOST\n/".ltrim($r->path(), '/')."\n".hash('sha256', $body);
        abort_unless(hash_equals(hash_hmac('sha256', $base, $inst->shared_secret), (string) $r->header('X-RA-Signature')), 401);
        $common = ['source_id' => 'required|uuid', 'kind' => 'required|in:demo,enquiry,trial_provisioned', 'data.business' => 'required|string|max:160', 'data.contact' => 'required|string|max:100', 'data.email' => 'required|email:rfc|max:190', 'data.phone' => 'nullable|string|max:40'];
        $trial = $r->input('kind') === 'trial_provisioned';
        $extra = $trial ? ['data.shop_id' => 'required|integer|min:1', 'data.business_mode' => 'required|in:retail,trade,both', 'data.message' => 'prohibited'] : ['data.message' => 'required|string|max:1500', 'data.shop_id' => 'prohibited', 'data.business_mode' => 'prohibited'];
        $v = Validator::make($r->json()->all(), $common + $extra);
        abort_if($v->fails(), 422, 'Invalid intake event.');
        // No unlisted fields accepted or stored, including keys and password hashes.
        $data = $v->validated();
        abort_unless(count(array_diff(array_keys($r->json()->all()), ['source_id','kind','data'])) === 0 && count(array_diff(array_keys($r->input('data')), array_keys($data['data']))) === 0, 422);
        try { $result = SalesIntake::receive($inst, $data, $body); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { throw $e; }
        catch (\Throwable) { abort(503, 'Intake temporarily unavailable.'); }
        return response()->json(['source_id' => $data['source_id'], 'result' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function review(Request $r)
    {
        abort_unless(config('crm_sales_intake.enabled'), 404);
        abort_unless($r->user() && $r->user()->can_('clients.create') && $r->user()->can_('clients.view_all'), 403);
        $items = DB::table('sales_intake_events')->where('result','review')->orderBy('id')->paginate(30);
        $items->through(fn ($e) => ['id' => $e->id, 'kind' => $e->kind, 'source' => $e->source_id, 'data' => json_decode(Crypt::decryptString($e->review_payload), true)]);
        return response()->view('sales-intake.review', compact('items'))->header('Cache-Control', 'no-store, private');
    }
}
