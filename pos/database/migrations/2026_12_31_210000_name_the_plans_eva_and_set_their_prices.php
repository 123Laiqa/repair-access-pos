<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 31 Dec 2026: "9.99, 19.99, 39.99, and 99.99", and the plans are called Eva Lite, Eva Standard, Eva Plus and Eva Pro.
// Keys and what each plan includes stay the same. Anything changed by hand in Super Admin is left alone, and shops that already asked
// for a plan or have one keep their own price. The audit log says what was changed and what was left ('marketing.eva_plans').
return new class extends Migration
{
    private const PLANS = ['agent-lite' => ['Lite', 900, 999], 'agent-standard' => ['Standard', 1900, 1999], 'agent-plus' => ['Plus', 3900, 3999], 'agent-pro' => ['Pro', 9900, 9999]];
    private const FIRST = [
        'agent-lite' => 'Repair Agent: 20 messages a day and 10 voice minutes a month', 'agent-standard' => 'Repair Agent: 50 messages a day and 30 voice minutes a month',
        'agent-plus' => 'Repair Agent: 100 messages a day and 100 voice minutes a month', 'agent-pro' => 'Repair Agent Pro: 150 messages a day and 1,200 voice minutes a month'];

    public function up(): void
    {
        if (!Schema::hasTable('ra_marketing_plans')) return;
        $changed = $left = [];
        foreach (self::PLANS as $key => [$name, $was, $now]) {
            if (!$p = DB::table('ra_marketing_plans')->where('key', $key)->first()) { $left[$key] = ['missing']; continue; }
            $set = [];
            foreach (['name' => [$name, 'Eva '.$name], 'price_pence' => [$was, $now], 'service' => ['Repair Agent plans', 'Eva plans']] as $field => [$old, $new]) {
                if ((string) $p->$field === (string) $old) $set[$field] = $new;
                elseif ((string) $p->$field !== (string) $new) $left[$key][] = $field;
            }
            // Only the name at the start of the first line, and in Pro's summary.
            if (str_starts_with((string) $p->features, self::FIRST[$key])) $set['features'] = 'Eva: '.explode(': ', $p->features, 2)[1];
            elseif (str_contains((string) $p->features, 'Repair Agent')) $left[$key][] = 'features';
            if ($p->summary === 'Everything, with the most from Repair Agent Pro.') $set['summary'] = 'Everything, with the most from Eva.';
            elseif (str_contains((string) $p->summary, 'Repair Agent')) $left[$key][] = 'summary';
            if (!$set) continue;
            $changed[$key] = array_map(fn ($f) => [$p->$f, $set[$f]], array_combine(array_keys($set), array_keys($set)));
            DB::table('ra_marketing_plans')->where('id', $p->id)->update($set + ['updated_at' => now()]);
        }
        $this->log('marketing.eva_plans', ['changed' => $changed, 'left' => $left]);
    }

    /** Puts back what up() changed, unless it was changed by hand since. */
    public function down(): void
    {
        if (!Schema::hasTable('ra_marketing_plans') || !Schema::hasTable('ra_audit_logs')) return;
        $did = json_decode((string) DB::table('ra_audit_logs')->whereIn('action', ['marketing.eva_plans', 'marketing.eva_plans_undone'])->orderByDesc('id')->value('details'), true);
        foreach ($did['changed'] ?? [] as $key => $fields) foreach ($fields as $field => [$old, $new]) DB::table('ra_marketing_plans')->where('key', $key)->where($field, $new)->update([$field => $old, 'updated_at' => now()]);
        $this->log('marketing.eva_plans_undone', []);
    }

    /** A new, empty system has nothing to report. */
    private function log(string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs') && DB::table('ra_shops')->exists()) DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => null, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
};
