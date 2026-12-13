<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * SEO A3c: customer photos and videos for the Google profile. Staff record the customer's consent at upload,
 * the owner checks each file before it can be used, and a withdrawal deletes the file.
 */
final class RaSeoMediaController extends Controller
{
    public const CONSENT_VERSION = 'v1';
    public const CONSENT = 'I agree that :shop may use this photo or video of my device or repair on its Google Business Profile, website and social media. '
        .'It does not show my face, my personal details or what is on my screen. I can withdraw this at any time by asking the shop, '
        .'and the shop will delete it and remove it from anywhere it has posted it.';
    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4'];

    public static function consentText(string $shop): string
    {
        return str_replace(':shop', $shop, self::CONSENT);
    }

    public function index(Request $request)
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        abort_if($branches->isEmpty(), 403, 'No branch to manage.');
        $media = DB::table('ra_seo_media')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->keys())
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->limit(60)->get();
        return view('ra.seo.media', ['branches' => $branches, 'media' => $media, 'owner' => $u->ra_role === 'owner',
            'consent' => self::consentText((string) DB::table('ra_shops')->where('id', $shop)->value('name'))]);
    }

    public function upload(Request $request)
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        $d = $request->validate([
            'branch_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(self::MIMES)), 'max:51200'],
            'caption' => ['nullable', 'string', 'max:200'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'The customer must agree to the consent wording before you upload.']);
        abort_unless($branches->has((int) $d['branch_id']), 403, 'Branch access denied.');
        $file = $request->file('file');
        $mime = (string) $file->getMimeType();
        $kind = str_starts_with($mime, 'video/') ? 'video' : 'photo';
        // Google's limits: photos 10 KB to 5 MB and at least 250 px; videos up to 75 MB (kept to 50 MB here).
        if ($kind === 'photo') {
            $size = @getimagesize($file->getRealPath());
            if ($file->getSize() > 5 * 1024 * 1024 || $file->getSize() < 10 * 1024 || !$size || $size[0] < 250 || $size[1] < 250) {
                return back()->withErrors(['file' => 'Photos must be between 10 KB and 5 MB and at least 250 × 250 pixels.']);
            }
        }
        $path = 'seo-media/'.$shop.'/'.Str::uuid().'.'.self::MIMES[$mime];
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        $shopName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        try {
            DB::table('ra_seo_media')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => (int) $d['branch_id'], 'kind' => $kind, 'path' => $path, 'mime' => $mime,
            'bytes' => (int) $file->getSize(), 'caption' => $d['caption'] ?? null, 'customer_name' => $d['customer_name'] ?? null,
            'consent_version' => self::CONSENT_VERSION, 'consent_text' => self::consentText($shopName), 'consent_recorded_by' => $u->id, 'consent_at' => now(),
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path); // never leave a file without its consent record
            throw $e;
        }
        return redirect()->route('ra.seo.media')->with('message', 'Uploaded. The shop owner checks it before it can be used.');
    }

    public function decide(Request $request, int $media)
    {
        [$u, $row] = $this->find($request, $media);
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can approve.');
        $d = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'checked' => ['exclude_unless:decision,approve', 'accepted'],
            'note' => ['nullable', 'string', 'max:255']], ['checked.accepted' => 'Confirm you checked the file before approving it.']);
        abort_unless($row->status === 'pending', 409, 'Already decided.');
        $approve = $d['decision'] === 'approve';
        if (!$approve && $row->path) Storage::disk('local')->delete($row->path);
        DB::table('ra_seo_media')->where('id', $row->id)->update(['status' => $approve ? 'approved' : 'rejected', 'path' => $approve ? $row->path : null,
            'decided_by' => $u->id, 'decided_at' => now(), 'decision_note' => $d['note'] ?? null, 'updated_at' => now()]);
        return redirect()->route('ra.seo.media')->with('message', $approve ? 'Approved. You can attach it to a Google post.' : 'Rejected and deleted.');
    }

    /** The customer changed their mind: delete the file now; keep the record of consent and withdrawal. */
    public function withdraw(Request $request, int $media)
    {
        [$u, $row] = $this->find($request, $media);
        abort_if($row->status === 'withdrawn', 409, 'Already withdrawn.');
        if ($row->path) Storage::disk('local')->delete($row->path);
        DB::table('ra_seo_media')->where('id', $row->id)->update(['status' => 'withdrawn', 'path' => null, 'decided_by' => $u->id, 'decided_at' => now(),
            'decision_note' => 'Consent withdrawn', 'updated_at' => now()]);
        $posted = DB::table('ra_gbp_posts')->where('media_id', $row->id)->where('status', 'approved')->count();
        return redirect()->route('ra.seo.media')->with('message', 'Withdrawn and deleted.'.($posted ? ' It was attached to '.$posted.' approved post(s): remove it from Google by hand too.' : ''));
    }

    public function show(Request $request, int $media)
    {
        [, $row] = $this->find($request, $media);
        abort_unless($row->path && isset(self::MIMES[$row->mime]) && Storage::disk('local')->exists($row->path), 404);
        return Storage::disk('local')->response($row->path, 'media-'.$row->id.'.'.self::MIMES[$row->mime], [
            'Content-Type' => $row->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'"]);
    }

    private function find(Request $request, int $id): array
    {
        $u = RaSeoSettingsController::admin($request);
        $row = DB::table('ra_seo_media')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($row && RaGbpController::branchesFor($u, (int) $u->ra_shop_id)->has((int) $row->ra_branch_id), 404);
        return [$u, $row];
    }
}
