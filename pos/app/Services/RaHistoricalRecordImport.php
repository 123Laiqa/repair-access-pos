<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaHistoricalRecordImport
{
    public static function issue(string $domain, array $row, bool $customerExists): ?string
    {
        $end = $domain === 'repairs' ? 'status_date' : 'updated_date';
        foreach (['source_date',$end] as $field) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$row[$field]);
            if (!$date || $date->format('Y-m-d H:i:s') !== $row[$field] || $date > now()) return 'Enter both original timestamps as YYYY-MM-DD HH:MM:SS, in the past.';
        }
        if ($row[$end] < $row['source_date']) return 'The later timestamp precedes the original creation date.';
        if ($domain === 'trade-ins') {
            if (!in_array($row['status'], ['at_counter','cancelled'], true)) return 'Choose an at-counter or cancelled historical trade-in request.';
            if (!preg_match('/^TRD-[0-9A-F]{12}$/D', $row['reference'])) return 'Use the original storefront trade-in reference.';
            if ((int)$row['amount_pence'] > 100000000) return 'The estimate exceeds the storefront amount limit.';
            if ($row['method'] !== 'store' || !in_array($row['payout'], ['bank','cash','credit'], true)) return 'Enter the original in-store method and requested payout option.';
            if (!filter_var($row['customer_email'], FILTER_VALIDATE_EMAIL) || strlen($row['customer_email']) > 200
                || strtolower($row['customer_email']) !== $row['customer_email']) return 'Enter the canonical lowercase email recorded on the original request.';
            if ($row['customer_name'] === '' || mb_strlen($row['customer_name']) > 160
                || !preg_match('/^[+0-9() .-]{7,32}$/D',$row['customer_phone'])) return 'Enter the original customer name and phone.';
            if ($row['model'] === '' || $row['device_brand'] === '' || !preg_match('/^sell-[1-9][0-9]{0,17}$/D',$row['model_id'])) return 'Enter the original model, brand and trade-in catalogue reference.';
            if (mb_strlen($row['notes']) > 1000) return 'Customer notes exceed the 1,000-character storefront limit.';
            foreach (['ownership_declared','terms_accepted'] as $field) {
                if (!in_array($row[$field], ['','0','1'],true)) return 'Use 1, 0 or a blank for each historical declaration.';
            }
            return null;
        }
        if (!in_array($row['status'], ['completed','cancelled'], true)) return 'Choose a completed or cancelled historical job.';
        if (!$customerExists) return 'Choose an existing customer from this shop.';
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,129}$/D',$row['reference'])) return 'Use a stable repair reference with letters, numbers, dashes or underscores.';
        if (trim($row['fault']) === '' || mb_strlen($row['fault']) > 3000) return 'Enter the reported fault in up to 3,000 characters.';
        if ( $row['device_brand'] === '' || $row['model'] === '' || mb_strlen($row['model']) > 130) return 'Enter a fault, device brand and model (up to 130 characters for the model).';
        if (!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$row['warranty_days']) || (int)$row['warranty_days'] > 65535) return 'Enter the historical warranty in whole days.';
        return null;
    }

    public function apply(string $domain, int $shop, int $branch, int $actor, array $rows, string $batch): int
    {
        try {
            return DB::transaction(function () use ($domain,$shop,$branch,$actor,$rows,$batch) {
                $active = DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)
                    ->where('is_active',true)->lockForUpdate()->first();
                abort_unless($active,403);
                $action = $domain === 'repairs' ? 'repair.history_imported' : 'trade_in.history_imported';
                if (DB::table('ra_audit_logs')->where('ra_shop_id',$shop)->where('actor_id',$actor)
                    ->where('action',$action)->where('details->batch',$batch)->exists()) return 0;
                foreach ($rows as $row) {
                    if ($domain === 'trade-ins') {
                        $this->insertTradeIn($shop, $branch, $row);
                        continue;
                    }
                    $customer = DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$row['customer_id'])->lockForUpdate()->first(['id']);
                    if (!$customer) throw ValidationException::withMessages(['file'=>'A customer changed after preview. Review the file again.']);
                    $id = DB::table('ra_repairs')->insertGetId([
                        'ra_shop_id'=>$shop, 'ra_branch_id'=>$branch, 'ra_customer_id'=>$customer->id,
                        'slug'=>$row['reference'], 'status'=>$row['status'], 'device_model'=>$row['model'],
                        'device_brand'=>$row['device_brand'], 'fault'=>$row['fault'], 'quote_pence'=>$row['amount_pence'],
                        'warranty_days'=>$row['warranty_days'], 'created_at'=>$row['source_date'], 'updated_at'=>$row['status_date'],
                    ]);
                    DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'old_status'=>null,'new_status'=>$row['status'],
                        'note'=>'Historical status imported from a spreadsheet.', 'created_at'=>$row['status_date'],'updated_at'=>$row['status_date']]);
                }
                DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>$action,
                    'details'=>json_encode(['batch'=>$batch,'branch'=>$branch,'count'=>count($rows)],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
                return count($rows);
            },3);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['file'=>'A reference is already in use. No rows were imported. Preview again.']);
        }
    }

    private function insertTradeIn(int $shop, int $branch, array $row): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_storefront_account_claims') &&
            DB::table('ra_storefront_account_claims')->where('ra_shop_id',$shop)->where('reference',$row['reference'])->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['file'=>'A reference already has account history. No rows were imported.']);
        }
        $details = ['items'=>[], 'brand'=>$row['device_brand']];
        foreach (['model','model_id','storage','condition','colour','payout','visit','method','notes'] as $key) {
            $details[$key] = $row[$key];
        }
        foreach (['terms_accepted','ownership_declared'] as $key) {
            if ($row[$key] !== '') $details[$key] = $row[$key] === '1';
        }
        DB::table('ra_storefront_requests')->insert([
            'ra_shop_id'=>$shop, 'ra_branch_id'=>$branch, 'kind'=>'sell', 'status'=>$row['status'],
            'reference'=>$row['reference'], 'request_key'=>(string)\Illuminate\Support\Str::uuid(),
            'fingerprint'=>hash('sha256',json_encode($row,JSON_THROW_ON_ERROR)), 'email_state'=>'archived',
            'customer_name'=>$row['customer_name'], 'customer_email'=>$row['customer_email'], 'customer_phone'=>$row['customer_phone'],
            'total_pence'=>$row['amount_pence'], 'details'=>json_encode($details,JSON_THROW_ON_ERROR),
            'created_at'=>$row['source_date'], 'updated_at'=>$row['updated_date'],
        ]);
    }
}
