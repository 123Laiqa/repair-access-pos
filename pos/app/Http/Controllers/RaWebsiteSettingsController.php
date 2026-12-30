<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Services\RaPaymentMethods;
use App\Services\RaServiceQuote;
use App\Services\RaWebsiteSettings;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Website Management: S1 site settings, S2 payments, S3 branch profiles, S4 services. Owner only. */
class RaWebsiteSettingsController extends Controller
{
    public function __construct(private RaWebsiteSettings $site, private RaPaymentMethods $pay, private RaServiceQuote $svc) {}

    private function owner(Request $request): int
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->trashed(), 403);
        abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function page(string $view, array $data)
    {
        return response()->view($view, $data)->header('Cache-Control', 'private, no-store');
    }

    private function storeImage(int $shopId, ?UploadedFile $file, string $field, array $mimes, int $maxKb): ?string
    {
        if (!$file) return null;
        if (!$file->isValid() || $file->getSize() > $maxKb * 1024) throw ValidationException::withMessages([$field => "Image must be under {$maxKb} KB."]);
        $mime = $file->getMimeType();
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'][$mime] ?? null;
        if (!$ext || !in_array($ext, $mimes, true)) throw ValidationException::withMessages([$field => 'Allowed types: '.implode(', ', $mimes).'.']);
        if ($ext !== 'ico' && !@getimagesize($file->getRealPath())) throw ValidationException::withMessages([$field => 'That file is not a readable image.']);
        $path = $shopId.'/'.$field.'-'.Str::lower(Str::random(16)).'.'.$ext;
        Storage::disk('local')->putFileAs('website-media/'.$shopId, $file, basename($path));
        return $path;
    }

    // ---------- S1 ----------

    public function site(Request $request)
    {
        $shopId = $this->owner($request);
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        $socials = DB::table('ra_shop_social_links')->where('ra_shop_id', $shopId)->get()->keyBy('channel');
        $recipients = DB::table('ra_booking_recipients')->where('ra_shop_id', $shopId)->whereNull('ra_branch_id')->orderBy('id')->pluck('email');
        $main = $this->site->mainBranchId($shopId);
        $mainBranch = $main ? DB::table('ra_branches')->where('id', $main)->first() : null;
        return $this->page('ra.website_settings.site', compact('shop', 'socials', 'recipients', 'mainBranch') + ['waNumber' => RaWebsiteSettings::whatsappNumber($shop->whatsapp_url)]);
    }

    public function saveSite(Request $request)
    {
        $shopId = $this->owner($request);
        $in = $request->only(['name', 'website_url', 'terms_url', 'privacy_url', 'whatsapp_url', 'repair_time_minutes', 'warranty_text', 'review_banner_enabled', 'review_rating', 'review_count', 'review_url', 'social']);
        if ($p = $this->storeImage($shopId, $request->file('logo'), 'logo', ['png', 'jpg', 'webp'], 1024)) $in['logo_path'] = $p;
        if ($p = $this->storeImage($shopId, $request->file('favicon'), 'favicon', ['png', 'ico'], 256)) $in['favicon_path'] = $p;
        if ($request->has('whatsapp_number')) {
            // The form asks for the number; an empty box keeps a special link (wa.me/message/...) unless it was ticked away.
            $now = DB::table('ra_shops')->where('id', $shopId)->value('whatsapp_url');
            $in['whatsapp_url'] = RaWebsiteSettings::whatsappLink($request->input('whatsapp_number'))
                ?? (RaWebsiteSettings::whatsappNumber($now) === '' && !$request->boolean('remove_whatsapp') ? $now : null);
        }
        if ($request->boolean('remove_logo')) $in['logo_path'] = null;
        if ($request->boolean('remove_favicon')) $in['favicon_path'] = null;
        $this->site->saveSite($shopId, $in, $request->user()->id);
        $emails = preg_split('/[\s,;]+/', (string) $request->input('recipients', ''), -1, PREG_SPLIT_NO_EMPTY);
        $this->site->saveRecipients($shopId, null, $emails, $request->user()->id);
        return back()->with('message', 'Site settings saved.');
    }

    // ---------- S3 ----------

    public function branches(Request $request)
    {
        $shopId = $this->owner($request);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shopId)->whereNull('deleted_at')->orderBy('name')->get();
        $main = (int) DB::table('ra_shops')->where('id', $shopId)->value('main_branch_id');
        return $this->page('ra.website_settings.branches', compact('branches', 'main'));
    }

    public function editBranch(Request $request, ?int $branchId = null)
    {
        $shopId = $this->owner($request);
        $branch = $branchId ? $this->site->branch($shopId, $branchId) : null;
        $hours = $branch ? $this->site->hours($branch->id) : collect(RaWebsiteSettings::DAYS)->map(fn ($d) => ['day' => $d, 'closed' => false, 'opens' => '09:00', 'closes' => '17:30'])->all();
        $main = (int) DB::table('ra_shops')->where('id', $shopId)->value('main_branch_id');
        $recipients = $branch ? DB::table('ra_booking_recipients')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branch->id)->pluck('email') : collect();
        return $this->page('ra.website_settings.branch_form', compact('branch', 'hours', 'main', 'recipients'));
    }

    public function saveBranch(Request $request, ?int $branchId = null)
    {
        $shopId = $this->owner($request);
        $in = $request->all();
        if ($request->hasFile('image')) $in['image_path'] = $this->storeImage($shopId, $request->file('image'), 'branch', ['png', 'jpg', 'webp'], 2048);
        if ($branchId) {
            $this->site->updateBranch($shopId, $branchId, $in, $request->user()->id);
            $id = $branchId;
        } else {
            $id = $this->site->createBranch($shopId, $in, $request->user()->id);
        }
        if (isset($in['image_path'])) DB::table('ra_branches')->where('id', $id)->where('ra_shop_id', $shopId)->update(['image_path' => $in['image_path']]);
        if ($request->has('recipients')) {
            $emails = preg_split('/[\s,;]+/', (string) $request->input('recipients', ''), -1, PREG_SPLIT_NO_EMPTY);
            $this->site->saveRecipients($shopId, $id, $emails, $request->user()->id);
        }
        return redirect()->route('ra.website.settings.branches')->with('message', $branchId ? 'Branch saved.' : 'Branch created.');
    }

    public function makeMain(Request $request, int $branchId)
    {
        $shopId = $this->owner($request);
        $this->site->setMain($shopId, $branchId, $request->user()->id);
        return back()->with('message', 'Main branch changed.');
    }

    // ---------- S2 ----------

    public function payments(Request $request)
    {
        $shopId = $this->owner($request);
        $mode = $this->pay->mode($shopId);
        return $this->page('ra.website_settings.payments', [
            'cards' => app(\App\Services\RaCardPaymentsSwitch::class)->state($shopId),
            'mode' => $mode, 'switches' => $this->pay->shopSwitches($shopId, $mode), 'matrix' => $this->pay->workflowMatrix($shopId),
            'klarna' => $this->pay->klarnaSource($shopId, $mode), 'stripeReady' => $this->pay->stripeReady($shopId, $mode),
            'wallets' => \App\Services\RaWebsiteWallets::enabled() ? ['row' => app(\App\Services\RaWebsiteWallets::class)->row($shopId),
                'current' => app(\App\Services\RaWebsiteWallets::class)->configFor($shopId) !== null,
                'review' => \App\Services\RaTestwebPaymentReview::ownerConfigScope($shopId,$mode),
                'ready' => app(\App\Services\RaWebsiteWallets::class)->canSync($shopId)] : null,
            'eligible' => collect(['buy', 'repair'])->mapWithKeys(fn ($w) => [$w => $this->pay->eligible($shopId, $w)])->all(),
        ]);
    }

    public function savePayments(Request $request)
    {
        $shopId = $this->owner($request);
        $this->pay->save($shopId, $request->only(['methods', 'workflow', 'klarna_secret_key', 'klarna_inherit']) + ['mode' => $this->pay->mode($shopId)], $request->user()->id);
        // The Apple Pay and Google Pay ticks in this form reach the website payment page too.
        $wallets = app(\App\Services\RaWebsiteWallets::class);
        $review=\App\Services\RaTestwebPaymentReview::ownerConfigScope($shopId,$this->pay->mode($shopId));
        $want=$review?$wallets->configuredWallets($shopId):[];
        $needsSync=$review?($wallets->configFor($shopId)!==null||in_array(true,$want,true)):(bool)$wallets->row($shopId);
        if ($needsSync && $wallets->canSync($shopId)) {
            $buy = $review?[]:$this->pay->eligible($shopId, 'buy');
            try { $wallets->save($shopId, $review?$want['apple_pay']:in_array('apple_pay', $buy, true), $review?$want['google_pay']:in_array('google_pay', $buy, true), $request->user()->id); }
            catch (\Illuminate\Validation\ValidationException $e) { return redirect()->route('ra.website.settings.payments')->withErrors($e->errors())->with('message', 'Payment settings saved, except Apple Pay and Google Pay.'); }
        }
        // Never flash a submitted secret back into the session.
        return redirect()->route('ra.website.settings.payments')->with('message', 'Payment settings saved.');
    }

    /** The one button that starts or stops website card payments. Starting needs a tick that real money will be taken. */
    public function cardPayments(Request $request)
    {
        $shopId = $this->owner($request);
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        if ($on) $request->validate(['understood' => 'accepted'], ['understood.accepted' => 'Tick the box to confirm, then press the button again.']);
        $switch = app(\App\Services\RaCardPaymentsSwitch::class);
        try {
            $on ? $switch->on($shopId, $request->user()->id) : $switch->off($shopId, $request->user()->id);
        } catch (ValidationException $e) {
            return redirect()->route('ra.website.settings.payments')->withErrors($e->errors());
        }
        return redirect()->route('ra.website.settings.payments')->with('message', $on
            ? 'Card payments are on. Customers can now pay by card on your website.' : 'Online payment methods for Buy are off. Repair payment settings and existing orders are unchanged.');
    }

    public function saveWallets(Request $request)
    {
        $shopId = $this->owner($request);
        app(\App\Services\RaWebsiteWallets::class)->save($shopId, $request->boolean('apple_pay'), $request->boolean('google_pay'), $request->user()->id);
        return redirect()->route('ra.website.settings.payments')->with('message', 'Saved. Your website payment page now follows your choice.');
    }

    // ---------- S4 ----------

    public function services(Request $request)
    {
        $shopId = $this->owner($request);
        $bands = collect(RaServiceQuote::BOOKING_TYPES)->mapWithKeys(fn ($l, $t) => [$t => $this->svc->bands($shopId, $t)])->all();
        $tariffs = collect(RaServiceQuote::BOOKING_TYPES)->mapWithKeys(fn ($l, $t) => [$t => $this->svc->tariffs($shopId, $t)])->all();
        $towns = collect(RaServiceQuote::BOOKING_TYPES)->mapWithKeys(fn ($l, $t) => [$t => $this->svc->towns($shopId, $t)])->all();
        $feeMode = DB::table('ra_shops')->where('id', $shopId)->value('distance_fee_mode') ?: 'replace';
        $pin = $this->svc->branchPin($shopId, null);
        $mainName = DB::table('ra_branches')->where('id', $this->site->mainBranchId($shopId))->value('name');
        return $this->page('ra.website_settings.services', ['methods' => $this->svc->methods($shopId), 'charges' => $this->svc->charges($shopId), 'bands' => $bands, 'tariffs' => $tariffs, 'towns' => $towns, 'feeMode' => $feeMode, 'pin' => $pin, 'mainName' => $mainName,
            'branchList' => DB::table('ra_branches')->where('ra_shop_id', $shopId)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'branchCharges' => $this->svc->branchCharges($shopId), 'returnPayer' => $this->svc->returnPayer($shopId),
            'collectionWindows' => \App\Services\RaCollectionWindows::settingsEnabled($shopId) ? app(\App\Services\RaCollectionWindows::class)->configured($shopId) : null]);
    }

    public function saveServices(Request $request)
    {
        $shopId = $this->owner($request);
        $actor = $request->user()->id;
        DB::transaction(function () use ($request, $shopId, $actor) {
            if ($request->has('collection_windows')) {
                if (!is_array($request->input('collection_windows'))) throw ValidationException::withMessages(['collection_windows'=>'Enter valid collection windows.']);
                app(\App\Services\RaCollectionWindows::class)->save($shopId,$request->input('collection_windows'),$actor);
            }
            $this->svc->saveMethods($shopId, (array) $request->input('methods', []), $actor);
            $this->svc->saveCharges($shopId, (array) $request->input('charges', []), $actor);
            foreach (array_keys(RaServiceQuote::BOOKING_TYPES) as $t) {
                $this->svc->saveBands($shopId, $t, (array) $request->input("bands.$t", []), $actor);
                $this->svc->saveTariffs($shopId, $t, (array) $request->input("tariffs.$t", []), $actor);
                $this->svc->saveTowns($shopId, $t, (array) $request->input("towns.$t", []), $actor);
            }
            $this->svc->setFeeMode($shopId, (string) $request->input('distance_fee_mode', 'replace'));
            if ($request->has('branch_charges')) $this->svc->saveBranchCharges($shopId, (array) $request->input('branch_charges', []), $actor);
            if ($request->has('postal_return_payer')) $this->svc->setReturnPayer($shopId, (string) $request->input('postal_return_payer'));
        });
        return back()->with('message', 'Service settings saved.');
    }

    public function previewQuote(Request $request)
    {
        $shopId = $this->owner($request);
        $d = $request->validate(['workflow' => 'required|string', 'method' => 'required|string', 'postcode' => 'nullable|string|max:12', 'town' => 'nullable|string|max:80', 'miles' => 'nullable|numeric|min:0|max:1000', 'branch_id' => 'nullable|integer|min:1']);
        return response()->json($this->svc->quote($shopId, $d['workflow'], $d['method'], array_filter(['postcode' => $d['postcode'] ?? null, 'town' => $d['town'] ?? null, 'miles' => $d['miles'] ?? null, 'branch_id' => $d['branch_id'] ?? null], fn ($v) => $v !== null)));
    }

    // ---------- public media ----------

    public function media(string $shop, string $file)
    {
        abort_unless(ctype_digit($shop) && preg_match('/^[a-z]+-[a-z0-9]{16}\.(png|jpg|webp|ico)$/', $file), 404);
        $path = 'website-media/'.$shop.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);
        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
