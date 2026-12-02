<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\File;

class RaTradeEvidenceController extends Controller
{
    private function job(Request $request, int $jobId): object
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed(), 403);
        $job = DB::table('ra_trade_jobs')->where('id', $jobId)->first();
        abort_unless($job, 404);
        $shop = (int) ($user->ra_shop_id ?? 0);
        $role = $user->ra_role;
        $approvedShop = $shop > 0 && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists();
        $sender = $approvedShop && (int) $job->sender_shop_id === $shop && in_array($role, ['owner', 'manager'], true);
        $provider = false;
        if ($approvedShop && $role === 'owner') {
            $provider = DB::table('ra_trade_provider_applications')
                ->where('id', $job->provider_application_id)
                ->where('ra_shop_id', $shop)
                ->where('status', 'approved')->exists();
        }
        abort_unless($sender || $provider, 403);
        return $job;
    }

    public function store(Request $request, int $jobId)
    {
        $job = $this->job($request, $jobId);
        abort_unless(Schema::hasTable('ra_trade_job_attachments'), 503);
        $data = $request->validate([
            'evidence' => ['required', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
            'caption' => ['nullable', 'string', 'max:300'],
        ]);
        $file = $request->file('evidence');
        $mime = $file->getMimeType();
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        abort_unless(isset($extensions[$mime]), 422);
        $dir = storage_path('app/private/ra_trade_evidence/' . $jobId);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            abort(500, 'Evidence storage unavailable');
        }
        $token = bin2hex(random_bytes(24));
        $stored = $token . '.' . $extensions[$mime];
        $file->move($dir, $stored);
        @chmod($dir . '/' . $stored, 0600);
        try {
            DB::transaction(function () use ($request, $job, $data, $file, $mime, $stored, $dir) {
                $name = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 180);
                $caption = $data['caption'] ?? null;
                DB::table('ra_trade_job_attachments')->insert([
                    'job_id' => $job->id,
                    'uploaded_by' => $request->user()->id,
                    'original_name' => $name,
                    'stored_name' => $stored,
                    'mime_type' => $mime,
                    'file_size' => filesize($dir . '/' . $stored),
                    'caption' => $caption,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('ra_trade_job_events')->insert([
                    'job_id' => $job->id, 'actor_id' => $request->user()->id,
                    'kind' => 'evidence', 'from_status' => $job->status,
                    'to_status' => $job->status,
                    'note' => $caption ? 'Evidence added: ' . $caption : 'Evidence attachment added',
                    'details' => json_encode(['filename' => $name]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            @unlink($dir . '/' . $stored);
            throw $e;
        }
        return redirect()->route('ra.trade.jobs.show', $jobId)->with('message', 'Evidence attached privately.');
    }

    public function download(Request $request, int $jobId, int $attachmentId)
    {
        $this->job($request, $jobId);
        $attachment = DB::table('ra_trade_job_attachments')
            ->where('id', $attachmentId)->where('job_id', $jobId)->first();
        abort_unless($attachment, 404);
        abort_unless((bool) preg_match('/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/D', $attachment->stored_name), 404);
        $dir = storage_path('app/private/ra_trade_evidence/' . $jobId);
        $path = $dir . '/' . $attachment->stored_name;
        $realDir = realpath($dir);
        $realPath = realpath($path);
        abort_unless($realDir && $realPath && str_starts_with($realPath, $realDir . DIRECTORY_SEPARATOR) && is_file($realPath), 404);
        return response()->download($realPath, $attachment->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
