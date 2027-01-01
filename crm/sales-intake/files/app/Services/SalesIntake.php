<?php

namespace App\Services;

use App\Models\PosInstallation;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\{Crypt, DB};

final class SalesIntake
{
    /** A single configured installation row serializes all matching and task creation. */
    public static function receive(PosInstallation $inst, array $event, string $body): string
    {
        return DB::transaction(function () use ($inst, $event, $body) {
            $owner = (int) config('crm_sales_intake.owner_id');
            abort_unless($owner > 0 && DB::table('users')->where('id', $owner)->where('status', 'active')->exists(), 503);
            $locked = PosInstallation::whereKey($inst->id)->where('active', true)->lockForUpdate()->first();
            abort_unless($locked && $locked->key === config('crm_sales_intake.installation'), 401);
            $source = ['installation_id' => $inst->id, 'source_id' => $event['source_id']];
            // Keyed fingerprint avoids a plain hash of contact data.
            $fingerprint = hash_hmac('sha256', $body, (string) config('app.key'));
            $past = DB::table('sales_intake_events')->where($source)->first();
            if ($past) {
                abort_unless(hash_equals($past->fingerprint, $fingerprint), 409);
                return $past->result;
            }
            $d = $event['data'];
            $trial = $event['kind'] === 'trial_provisioned';
            $shop = $trial ? (int) $d['shop_id'] : null;
            $email = mb_strtolower(trim($d['email']));
            $business = mb_strtolower(trim($d['business']));
            $named = DB::table('clients')->whereRaw('lower(legal_name) = ?', [$business])->orWhereRaw('lower(trading_name) = ?', [$business])->pluck('id');
            $emailed = DB::table('contacts')->whereRaw('lower(email) = ?', [$email])->pluck('client_id');
            $candidates = $named->merge($emailed)->unique()->values();
            $matched = $named->intersect($emailed)->unique()->values();
            $mapped = $trial ? DB::table('pos_mappings')->where(['pos_installation_id' => $inst->id, 'pos_shop_id' => $shop])->first() : null;
            $client = null;
            $review = false;
            if ($mapped) {
                // Existing explicit mapping wins only if no contradictory identity evidence.
                $client = DB::table('clients')->find($mapped->client_id);
                $review = !$client || ($candidates->isNotEmpty() && $candidates->diff([$mapped->client_id])->isNotEmpty());
            } elseif ($candidates->isEmpty()) {
                $clientId = DB::table('clients')->insertGetId([
                    // Query-builder inserts do not run the client model creation hook.
                    'uuid' => (string) Str::uuid(),
                    'legal_name' => trim($d['business']), 'status' => $trial ? 'onboarding' : 'prospect',
                    'account_owner_id' => $owner, 'timezone' => 'Europe/London', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $client = DB::table('clients')->find($clientId);
                DB::table('contacts')->insert([
                    'client_id' => $clientId, 'name' => trim($d['contact']), 'email' => $email, 'phone' => $d['phone'] ?? null,
                    'preferred_channel' => 'email', 'marketing_consent' => false, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($candidates->count() === 1 && $matched->count() === 1) {
                $client = DB::table('clients')->find($matched->first());
                // An anonymous form never modifies a live customer; only intake-created prospects may collect history.
                $review = !$client || (!$trial && ($client->status !== 'prospect' || !DB::table('sales_intake_events')->where('client_id', $client->id)->where('result','recorded')->exists()));
                // Never infer a second branch/shop match from a shared business email.
                if ($trial && $client && DB::table('pos_mappings')->where('client_id', $client->id)->exists()) $review = true;
            } else {
                $review = true;
            }
            if ($review || !$client) {
                DB::table('sales_intake_events')->insert($source + [
                    'kind' => $event['kind'], 'fingerprint' => $fingerprint, 'result' => 'review', 'shop_id' => $shop,
                    'review_payload' => Crypt::encryptString(json_encode($d, JSON_THROW_ON_ERROR)), 'created_at' => now(), 'updated_at' => now(),
                ]);
                return 'review';
            }
            if ($trial) {
                if (!$mapped) DB::table('pos_mappings')->insert([
                    'client_id' => $client->id, 'pos_installation_id' => $inst->id, 'pos_shop_id' => $shop, 'portal_enabled' => false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($client->status === 'prospect') DB::table('clients')->where('id', $client->id)->update(['status' => 'onboarding', 'updated_at' => now()]);
                if (in_array($client->status, ['prospect','onboarding'], true) && !DB::table('sales_intake_onboarding')->where('client_id', $client->id)->exists()) {
                    // Existing CRM task convention. Keep commercial activation separate.
                    $taskId = DB::table('work_tasks')->insertGetId([
                        'client_id' => $client->id, 'kind' => 'other', 'title' => 'Review provisioned trial',
                        'instructions' => 'Check delivery readiness and agreed onboarding needs. No subscription activation or marketing consent is implied.',
                        'owner_user_id' => $owner, 'due_at' => now()->addDay(), 'status' => 'todo', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('sales_intake_onboarding')->insert(['client_id' => $client->id, 'task_id' => $taskId]);
                }
            }
            $id = DB::table('sales_intake_events')->insertGetId($source + [
                'kind' => $event['kind'], 'fingerprint' => $fingerprint, 'result' => 'recorded', 'shop_id' => $shop,
                'client_id' => $client->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('activities')->insert([
                'client_id' => $client->id, 'type' => 'sales.'.$event['kind'], 'visibility' => 'internal',
                'summary' => $trial ? 'Verified trial provisioned (not delivered or commercially activated). Business mode: '.$d['business_mode'] : ucfirst($event['kind']).' request (unverified contact): '.$d['message'],
                'actor_label' => 'Repair Access sales intake', 'subject_type' => 'sales_intake_event', 'subject_id' => $id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return 'recorded';
        }, 3);
    }
}
