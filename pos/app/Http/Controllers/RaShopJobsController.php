<?php

namespace App\Http\Controllers;

use App\Services\ShopJobs\JobWords;
use App\Services\ShopJobs\ShopJobs as J;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The five set jobs: the shop's settings, late repair messages, past alerts, and which plans include each job. */
final class RaShopJobsController extends Controller
{
    private function manager(Request $r): object
    {
        abort_unless(J::manages($r->user()), 404);
        return $r->user();
    }

    public function index(Request $r)
    {
        $shop = (int) $this->manager($r)->ra_shop_id; $may = J::allowed($shop); $jobs = [];
        foreach (J::JOBS as $k => [$name, $about]) {
            $jobs[$k] = J::job($shop, $k); $jobs[$k]->name = $name; $jobs[$k]->about = $about; $jobs[$k]->may = in_array($k, $may, true);
            if (isset(J::TEMPLATES[$k])) { $t = J::template($shop, $k); $jobs[$k]->subject = $t['subject']; $jobs[$k]->text = JobWords::text($t); }
        }
        $closes = J::closing($shop);
        $done = DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->whereIn('status', ['sent', 'failed', 'skipped'])->orderByDesc('updated_at')->orderByDesc('id')->limit(20)->get();
        return response()->view('ra.shop-jobs.index', ['jobs' => $jobs, 'texts' => J::texts(), 'ai' => JobWords::available($shop), 'closes' => $closes?->format('g:ia'), 'done' => $done,
            'words' => session('job_words')])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $r, string $job)
    {
        $u = $this->manager($r); abort_unless(isset(J::JOBS[$job]), 404);
        $d = $r->validate(['enabled' => 'nullable|boolean', 'days' => 'nullable|array', 'days.*' => 'integer|in:1,7,30', 'channel' => 'nullable|in:email,sms', 'level' => 'nullable|integer|between:0,1000',
            'time' => 'nullable|date_format:H:i', 'link' => 'nullable|string|max:255', 'hours' => 'nullable|integer|between:0,72', 'subject' => 'sometimes|required|string|max:200', 'text' => 'sometimes|required|string|max:3000']);
        DB::transaction(function () use ($u, $job, $d) {
            J::save($u, $job, $d);
            if (isset(J::TEMPLATES[$job], $d['subject'], $d['text'])) JobWords::save($u, $job, $d['subject'], $d['text']);
        });
        return redirect()->to(route('ra.shop_jobs').'#'.$job)->with('message', J::JOBS[$job][0].(empty($d['enabled']) ? ': saved, and off.' : ': saved, and on.'));
    }

    /** New wording for the box. Nothing is saved until the person saves it. */
    public function words(Request $r, string $job)
    {
        $shop = (int) $this->manager($r)->ra_shop_id; abort_unless(isset(J::TEMPLATES[$job]) && J::allows($shop, $job), 404);
        $t = JobWords::suggest($shop, $job); $back = redirect()->to(route('ra.shop_jobs').'#'.$job);
        return $t === null ? $back->withErrors(['words' => 'No new wording this time. Your words are unchanged.']) : $back->with('job_words', [$job => $t])->with('message', 'New wording is in the box. Read it, then save it if you like it.');
    }

    public function show(Request $r, int $id)
    {
        $run = DB::table('ra_shop_job_runs')->where('ra_shop_id', $this->manager($r)->ra_shop_id)->where('id', $id)->whereNotNull('body')->first();
        abort_unless($run, 404);
        return response()->view('ra.shop-jobs.show', ['run' => $run])->header('Cache-Control', 'no-store, private');
    }

    public function late(Request $r)
    {
        abort_unless(J::repairs($r->user()), 404);
        return response()->view('ra.shop-jobs.late', ['drafts' => J::drafts($r->user())])->header('Cache-Control', 'no-store, private');
    }

    public function answer(Request $r, int $id)
    {
        abort_unless(J::repairs($r->user()), 404);
        $d = $r->validate(['do' => 'required|in:send,skip', 'text' => 'required_if:do,send|nullable|string|max:3000', 'date' => 'nullable|date_format:Y-m-d|after_or_equal:'.now('Europe/London')->toDateString()]);
        $ok = J::answer($r->user(), $id, $d['do'] === 'send', (string) ($d['text'] ?? ''), $d['date'] ?? null);
        return redirect()->route('ra.shop_jobs.late')->with('message', $d['do'] === 'skip' ? 'Taken off the list. Nothing was sent.' : ($ok ? 'Sent to the customer.' : 'It was not sent. Please contact the customer another way.'));
    }

    /** Super Admin: which jobs each plan includes. */
    public function plans(Request $r)
    {
        $u = $r->user(); abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403); abort_unless(Schema::hasTable('ra_shop_job_plans'), 404);
        if ($r->isMethod('post')) {
            $d = $r->validate(['in' => 'nullable|array', 'in.*' => 'array', 'in.*.*' => 'boolean']);
            foreach (J::PLANS as $p => $_) foreach (J::JOBS as $k => $_2) DB::table('ra_shop_job_plans')->updateOrInsert(['plan' => $p, 'job' => $k], ['enabled' => !empty($d['in'][$p][$k]), 'updated_at' => now(), 'created_at' => now()]);
            J::log(null, (int) $u->id, 'shop_jobs.plans_saved', ['plans' => J::inPlans()]);
            return back()->with('message', 'Saved.');
        }
        return view('ra.shop-jobs.plans', ['in' => J::inPlans(), 'shops' => trim((string) config('ra_shop_jobs.shops'))]);
    }
}
