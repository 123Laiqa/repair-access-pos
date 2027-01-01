<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaAppBuilder as Builder;
use App\Services\RaAppReviewQueue;
use App\Services\RaThemeShop;
use App\Support\RaActiveBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RaAppBuilderController extends Controller
{
    private function context(Request $r, bool $owner = true): Builder
    {
        abort_unless(Builder::pilot() && $r->getHost() === config('ra_mobile_builder.staff_host') && $r->isSecure() && $r->getPort() === 443, 404);
        $u = $r->user();
        abort_if($owner && $u->ra_role !== 'owner', 403);

        return new Builder($u, (int) $u->ra_shop_id, (int) config('ra_mobile_builder.branch'));
    }

    private function page(string $view, array $data = [])
    {
        return response()->view('ra.mobile-builder.'.$view, $data)->withHeaders([
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
        ]);
    }

    private function samples(array $services): array
    {
        if (in_array('bulk', $services, true)) {
            $services[] = 'repair';
        }
        if (in_array('history', $services, true)) {
            $services[] = 'parts';
        }

        return array_values(array_filter(RaThemeShop::sampleItems(in_array('parts', $services, true)), fn ($item) => in_array($item['channel'], $services, true)));
    }

    public function index(Request $r)
    {
        $b = $this->context($r, false);
        $manager = $b->actor->ra_role === 'manager';
        $binding = $b->binding(false);
        $ready = $binding && $binding->id === config('ra_mobile_builder.binding');
        $options = array_filter(['retail' => $b->services('retail'), 'trade' => $b->services('trade')]);
        $kind = $r->query('kind', array_key_first($options));
        abort_unless(is_string($kind) && isset($options[$kind]), 403);
        $history = $ready ? $b->revisions($kind)->get(['id', 'status']) : collect();
        $row = $ready ? $b->revisions($kind)->first() : null;
        if ($manager && $row?->status === 'draft') {
            $row = null;
        }
        $history = $history->reject(fn ($item) => $manager && $item->status === 'draft');
        $events = DB::table('ra_app_events')->whereIn('revision', $history->pluck('id'))->orderByDesc('id')->get();
        $data = $row ? json_decode($row->snapshot, true) : null;
        $valid = $row && $b->usable($kind, $data);
        if ($r->has('confirm')) {
            abort_unless($valid && (string) $row->id === $r->query('confirm'), 409);
        }
        $brand = $b->brand();
        $ticket = $manager && $valid ? RaAppReviewQueue::ticket($b, $kind, $row->id) : null;

        return $this->page('index', compact('ticket', 'manager', 'binding', 'ready', 'options', 'kind', 'events', 'row', 'data', 'valid', 'brand')
            + ['themes' => Builder::catalogue($kind), 'host' => Builder::host(), 'items' => $this->samples(array_keys($options[$kind]))]);
    }

    public function requestHost(Request $r)
    {
        $b = $this->context($r);
        $r->validate(['host' => ['required', Rule::in([Builder::host()])], 'confirm' => 'accepted']);
        DB::transaction(function () use ($b) {
            DB::table('ra_shops')->where('id', $b->shop)->lockForUpdate()->first();
            if (! $b->binding(false)) {
                DB::table('ra_app_bindings')->insert($b->scope() + ['id' => Str::uuid()->toString(), 'host' => Builder::host(), 'requested_by' => $b->actor->id, 'created_at' => now()]);
            }
        });

        return to_route('ra.builder.index');
    }

    public function draft(Request $r)
    {
        $b = $this->context($r);
        $kind = $r->validate(['kind' => 'required|in:retail,trade'])['kind'];
        $in = $r->validate(['theme' => ['required', Rule::in(array_keys(Builder::catalogue($kind)))],
            'services' => 'required|array|list|min:1', 'services.*' => ['string', 'distinct', Rule::in(array_keys($b->services($kind)))],
            'platforms' => 'required|array|list|min:1', 'platforms.*' => 'distinct|in:iOS,Android',
            'colour' => 'required|regex:/^#[0-9a-fA-F]{6}$/D', 'notes' => 'nullable|string|max:1500', 'rights' => 'accepted', 'base' => 'required|integer|min:0']);
        $brand = $b->brand();
        $brand['colour'] = RaThemeShop::readable($in['colour']);
        $payload = ['theme' => $in['theme'], 'renderer' => Builder::renderer($in['theme']), 'services' => $in['services'], 'platforms' => $in['platforms'], 'brand' => $brand,
            'notes' => $in['notes'] ?? '', 'preview' => 'https://'.Builder::host().'/app-preview', 'branding_approved_by' => $b->actor->id];
        if (isset(Builder::CONCEPTS[$kind][$in['theme']])) {
            $layout = $r->validate([
                'bottom' => 'sometimes|array|list|max:4',
                'bottom.*' => ['string', 'distinct', Rule::in($in['services'])],
            ]);
            $payload['bottom'] = $layout['bottom'] ?? [];
        }
        DB::transaction(function () use ($b, $kind, $in, $payload) {
            DB::table('ra_shops')->where('id', $b->shop)->lockForUpdate()->first();
            $previous = $b->revisions($kind)->first();
            abort_unless((int) $in['base'] === ($previous->id ?? 0) && (! $previous || in_array($previous->status, ['draft', 'changes requested', 'blocked'], true)), 409);
            $id = DB::table('ra_app_revisions')->insertGetId($b->scope() + ['kind' => $kind, 'binding' => $b->binding()->id, 'snapshot' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_by' => $b->actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $b->event($id, 'draft');
        });

        return to_route('ra.builder.index', ['kind' => $kind]);
    }

    public function review(Request $r)
    {
        $b = $this->context($r, false);
        $in = $r->validate(['kind' => 'required|in:retail,trade', 'id' => 'required|integer', 'status' => 'required|string',
            'note' => 'required_unless:status,submitted,approved|nullable|string|max:1000', 'confirm' => 'accepted']);
        DB::transaction(function () use ($b, $in) {
            DB::table('ra_shops')->where('id', $b->shop)->lockForUpdate()->first();
            $row = $b->current($in['kind'], (int) $in['id']);
            $next = $in['status'];
            $owner = in_array($row->status, ['draft', 'preview ready'], true);
            if ($next === 'submitted' && $row->status === 'submitted' && $b->actor->ra_role === 'owner') {
                return;
            }
            abort_unless(($b->actor->ra_role === 'owner') === $owner, 403);
            abort_unless(in_array($next, Builder::NEXT[$row->status] ?? [], true), 409);
            DB::table('ra_app_revisions')->where($b->scope())->where('id', $row->id)->update(['status' => $next, 'updated_at' => now()]);
            $b->event($row->id, $next, $in['note'] ?? null);
        });

        return to_route('ra.builder.index', ['kind' => $in['kind']]);
    }

    public function launch(Request $r)
    {
        $b = $this->context($r, false);
        $row = $b->current($r->string('kind')->toString(), $r->integer('id'));
        abort_if($row->status === 'draft' && $b->actor->ra_role !== 'owner', 403);
        $code = Str::random(64);
        Cache::put('mobile:'.hash('sha256', $code), [$b->actor->id, $row->kind, $row->id, $b->binding()->id], 90);

        return redirect()->away('https://'.Builder::host().'/app-preview#'.$code, 303, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function preview(Request $r)
    {
        abort_unless($r->isSecure() && $r->getPort() === 443 && $r->getHost() === Builder::host() && config('ra_mobile_builder.binding'), 404);
        $nonce = Str::random(32);
        $policy = "default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
        if ($r->isMethod('GET')) {
            return $this->page('entry', compact('nonce'))->header('Content-Security-Policy', $policy);
        }
        $key = 'mobile:'.hash('sha256', $r->validate(['code' => 'required|string|size:64'])['code']);
        $grant = Cache::lock($key.':lock', 10)->get(fn () => Cache::pull($key));
        abort_unless($grant && $grant[3] === config('ra_mobile_builder.binding'), 403);
        [$actor,$kind,$id] = $grant;
        $user = User::findOrFail($actor);
        abort_unless(RaActiveBranch::set($user, (int) config('ra_mobile_builder.branch')), 403);
        $b = new Builder($user, (int) $user->ra_shop_id, (int) config('ra_mobile_builder.branch'));
        $row = $b->current($kind, $id);
        $data = json_decode($row->snapshot, true);
        abort_if($row->status === 'draft' && $user->ra_role !== 'owner', 403);
        unset($data['notes'], $data['branding_approved_by']);
        $confirm = 'https://'.config('ra_mobile_builder.staff_host').'/pos/mobile-builder?kind='.$kind.'&confirm='.$id.'#review';
        $owner = $user->ra_role === 'owner';
        $items = $this->samples($data['services']);

        return $this->page('preview', compact('nonce', 'row', 'data', 'confirm', 'owner', 'kind', 'items'))->header('Content-Security-Policy', $policy);
    }
}
