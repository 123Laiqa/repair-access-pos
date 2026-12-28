<?php

namespace App\Services\Printing;

use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * A small program on a shop computer (resources/print-agent/ra_print_agent.py) asks for print jobs for its branch
 * and sends them to the receipt printer on the shop's network. The POS only queues plain text; nothing is pushed
 * into the shop's network from outside.
 */
final class RaPrintAgent
{
    public const KINDS = ['receipt' => 'Receipt', 'repair_ticket' => 'Repair ticket', 'test' => 'Test page'];

    public static function available(): bool
    {
        return (bool) config('ra_print_agent.enabled') && Schema::hasTable('ra_print_jobs');
    }

    public static function issue(int $shopId, int $branchId, string $name, int $actor): array
    {
        abort_unless(DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $shopId)->where('is_active', 1)->exists(), 422);
        abort_if(DB::table('ra_print_agents')->where('ra_shop_id', $shopId)->whereNull('revoked_at')->count() >= (int) config('ra_print_agent.agents_per_shop', 10), 422, 'Revoke an old print agent first.');
        $token = 'rapa_'.Str::lower(Str::random(40));
        $id = DB::table('ra_print_agents')->insertGetId(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'name' => trim($name) ?: 'Shop computer',
            'token_hash' => hash('sha256', $token), 'token_last4' => substr($token, -4), 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        self::audit($shopId, $actor, 'print_agent.issued', ['agent_id' => $id, 'branch_id' => $branchId]);
        return [$id, $token];
    }

    public static function revoke(int $shopId, int $agentId, int $actor): bool
    {
        $n = DB::table('ra_print_agents')->where('ra_shop_id', $shopId)->where('id', $agentId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        if ($n) {
            // Pages waiting for a printer that is gone can come out of any other one at the branch.
            if (self::named()) DB::table('ra_print_jobs')->where('for_agent_id', $agentId)->whereIn('status', ['queued', 'claimed'])->update(['for_agent_id' => null, 'updated_at' => now()]);
            DB::table('ra_print_jobs')->where('ra_print_agent_id', $agentId)->where('status', 'claimed')->update(['status' => 'queued', 'ra_print_agent_id' => null, 'claimed_at' => null, 'updated_at' => now()]);
            self::audit($shopId, $actor, 'print_agent.revoked', ['agent_id' => $agentId]);
        }
        return (bool) $n;
    }

    public static function agentFromToken(?string $token): ?object
    {
        if (!$token || !preg_match('/^rapa_[a-z0-9]{40}$/', $token)) return null;
        $a = DB::table('ra_print_agents as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')->join('ra_branches as b', 'b.id', '=', 'a.ra_branch_id')
            ->where('a.token_hash', hash('sha256', $token))->whereNull('a.revoked_at')->where('s.status', 'approved')->where('b.is_active', 1)->first(['a.*']);
        return $a && hash_equals($a->token_hash, hash('sha256', $token)) ? $a : null;
    }

    public static function hasAgent(int $shopId, int $branchId): bool
    {
        return self::available() && DB::table('ra_print_agents')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->whereNull('revoked_at')->exists();
    }

    /** Printers at this branch, by the name each shop computer was given. */
    public static function printers(int $shopId, int $branchId)
    {
        return self::available() ? DB::table('ra_print_agents')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->whereNull('revoked_at')->orderBy('name')->get(['id', 'name']) : collect();
    }

    private static function named(): bool
    {
        static $has;
        return $has ??= Schema::hasColumn('ra_print_jobs', 'for_agent_id');
    }

    public static function queue(int $shopId, int $branchId, string $kind, string $body, ?int $actor, ?string $ref = null, ?int $printer = null): int
    {
        abort_if($printer && !self::printers($shopId, $branchId)->contains('id', $printer), 422, 'Choose a printer at this branch.');
        abort_unless(isset(self::KINDS[$kind]), 422);
        abort_unless(self::hasAgent($shopId, $branchId), 422, 'This branch has no print agent yet.');
        abort_if(strlen($body) > (int) config('ra_print_agent.max_bytes', 20000), 422);
        return DB::table('ra_print_jobs')->insertGetId(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'kind' => $kind, 'source_ref' => $ref,
            'body' => $body, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()] + ($printer && self::named() ? ['for_agent_id' => $printer] : []));
    }

    /** Give the agent up to a few waiting jobs for its own branch. Stale claims go back in the queue first. */
    public static function claim(object $agent, ?string $version = null): array
    {
        $timeout = now()->subSeconds((int) config('ra_print_agent.claim_timeout_seconds', 300));
        $max = (int) config('ra_print_agent.max_attempts', 3);
        DB::table('ra_print_jobs')->where('ra_branch_id', $agent->ra_branch_id)->where('status', 'claimed')->where('claimed_at', '<', $timeout)
            ->where('attempts', '>=', $max)->update(['status' => 'failed', 'error' => 'The printer never confirmed this job.', 'finished_at' => now(), 'updated_at' => now()]);
        DB::table('ra_print_jobs')->where('ra_branch_id', $agent->ra_branch_id)->where('status', 'claimed')->where('claimed_at', '<', $timeout)
            ->update(['status' => 'queued', 'ra_print_agent_id' => null, 'claimed_at' => null, 'updated_at' => now()]);
        DB::table('ra_print_jobs')->where('ra_shop_id', $agent->ra_shop_id)->where('created_at', '<', now()->subDays((int) config('ra_print_agent.keep_days', 7)))->delete();
        DB::table('ra_print_agents')->where('id', $agent->id)->update(['last_seen_at' => now()] + ($version ? ['last_seen_version' => mb_substr(preg_replace('/[^\w.\-]/', '', $version), 0, 20)] : []));

        $jobs = [];
        $ids = DB::table('ra_print_jobs')->where('ra_shop_id', $agent->ra_shop_id)->where('ra_branch_id', $agent->ra_branch_id)->where('status', 'queued')
            ->when(self::named(), fn ($q) => $q->where(fn ($w) => $w->whereNull('for_agent_id')->orWhere('for_agent_id', $agent->id)))->orderBy('id')->limit((int) config('ra_print_agent.claim_batch', 5))->pluck('id');
        foreach ($ids as $id) {
            // Only one agent can win each job, even when two computers ask at the same moment.
            $won = DB::table('ra_print_jobs')->where('id', $id)->where('status', 'queued')
                ->update(['status' => 'claimed', 'ra_print_agent_id' => $agent->id, 'claimed_at' => now(), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
            if ($won) {
                $j = DB::table('ra_print_jobs')->where('id', $id)->first(['id', 'kind', 'body']);
                $jobs[] = ['id' => (int) $j->id, 'kind' => $j->kind, 'text' => $j->body, 'cut' => true];
            }
        }
        return $jobs;
    }

    public static function finish(object $agent, int $jobId, bool $printed, ?string $error): bool
    {
        $job = DB::table('ra_print_jobs')->where('id', $jobId)->where('ra_print_agent_id', $agent->id)->where('status', 'claimed')->first();
        if (!$job) return false;
        $retry = !$printed && $job->attempts < (int) config('ra_print_agent.max_attempts', 3);
        DB::table('ra_print_jobs')->where('id', $jobId)->update($printed
            ? ['status' => 'printed', 'finished_at' => now(), 'error' => null, 'updated_at' => now()]
            : ($retry ? ['status' => 'queued', 'ra_print_agent_id' => null, 'claimed_at' => null, 'error' => self::clean($error), 'updated_at' => now()]
                : ['status' => 'failed', 'finished_at' => now(), 'error' => self::clean($error), 'updated_at' => now()]));
        return true;
    }

    private static function clean(?string $s): string
    {
        $s = preg_replace('/[^\x20-\x7E]/', '', (string) $s);
        return mb_substr($s !== '' ? $s : 'The printer reported a problem.', 0, 255);
    }

    // ---- Plain-text layouts for an 80mm printer -------------------------------------------------------------

    private static function w(): int { return (int) config('ra_print_agent.width', 48); }
    private static function money(int $p): string { return '£'.number_format($p / 100, 2); }
    private static function centre(string $s): string { $s = mb_substr($s, 0, self::w()); return str_repeat(' ', intdiv(self::w() - mb_strlen($s), 2)).$s; }
    private static function pair(string $l, string $r): string
    {
        $l = mb_substr($l, 0, max(1, self::w() - mb_strlen($r) - 1));
        return $l.str_repeat(' ', max(1, self::w() - mb_strlen($l) - mb_strlen($r))).$r;
    }
    private static function rule(): string { return str_repeat('-', self::w()); }
    private static function wrap(string $s): array { return explode("\n", wordwrap(preg_replace('/\s+/', ' ', trim($s)), self::w(), "\n", true)); }

    private static function header(object $shop, object $branch): array
    {
        $out = [self::centre((string) $shop->name), self::centre((string) $branch->name)];
        if (!empty($branch->address)) foreach (self::wrap((string) $branch->address) as $l) $out[] = self::centre($l);
        if (!empty($branch->phone)) $out[] = self::centre((string) $branch->phone);
        return $out;
    }

    public static function receiptText(int $shopId, int $saleId): array
    {
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->first();
        abort_unless($sale, 404);
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        $branch = DB::table('ra_branches')->where('id', $sale->ra_branch_id)->first();
        $out = array_merge(self::header($shop, $branch), [self::rule(), self::pair('Receipt #'.$sale->id, \Carbon\Carbon::parse($sale->created_at)->setTimezone('Europe/London')->format('d/m/Y H:i')), self::rule()]);
        foreach (DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->orderBy('id')->get() as $l) {
            $out[] = mb_substr((string) $l->product_name, 0, self::w());
            $out[] = self::pair('  '.$l->quantity.' x '.self::money((int) $l->unit_pence), self::money((int) $l->line_pence));
        }
        $out[] = self::rule();
        $out[] = self::pair('Total', self::money((int) $sale->total_pence));
        $out[] = self::pair('  includes VAT', self::money((int) $sale->vat_pence));
        $out[] = self::pair('Paid ('.str_replace('_', ' ', (string) $sale->payment_method).')', self::money((int) $sale->paid_pence));
        if ((int) $sale->change_pence > 0) $out[] = self::pair('Change', self::money((int) $sale->change_pence));
        $out[] = '';
        $out[] = self::centre('Thank you');
        return [(int) $sale->ra_branch_id, implode("\n", $out)."\n"];
    }

    public static function repairTicketText(int $shopId, int $repairId): array
    {
        $r = DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->where('r.ra_shop_id', $shopId)->where('r.id', $repairId)
            ->first(['r.*', 'c.name as customer_name']);
        abort_unless($r, 404);
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        $branch = DB::table('ra_branches')->where('id', $r->ra_branch_id)->first();
        $first = trim(strtok((string) $r->customer_name, ' ') ?: '');
        $out = array_merge(self::header($shop, $branch), [self::rule(), self::centre('REPAIR RA-R'.$r->id), self::rule(),
            self::pair('Booked', \Carbon\Carbon::parse($r->created_at)->setTimezone('Europe/London')->format('d/m/Y H:i')),
            'Customer: '.($first !== '' ? $first : '-'), 'Device: '.mb_substr($r->device_brand.' '.$r->device_model, 0, self::w() - 8)]);
        $out[] = 'Fault:';
        foreach (array_slice(self::wrap((string) $r->fault), 0, 6) as $l) $out[] = $l;
        if ((int) $r->quote_pence > 0) $out[] = self::pair('Quote', self::money((int) $r->quote_pence));
        if ($r->due_date) $out[] = self::pair('Ready by', \Carbon\Carbon::parse($r->due_date)->format('d/m/Y'));
        $out[] = self::rule();
        $out[] = 'Please bring this ticket when you collect.';
        return [(int) $r->ra_branch_id, implode("\n", $out)."\n"];
    }

    public static function testText(int $shopId, int $branchId): string
    {
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        $branch = DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $shopId)->first();
        abort_unless($branch, 404);
        return implode("\n", array_merge(self::header($shop, $branch), [self::rule(), self::centre('Test page'),
            self::centre(now('Europe/London')->format('d/m/Y H:i')), self::pair('Pound sign check', self::money(1234)), self::rule(),
            'If you can read this, the print agent works.'])) ."\n";
    }

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
