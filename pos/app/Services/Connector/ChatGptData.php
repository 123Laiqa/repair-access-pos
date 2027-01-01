<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Support\RaActiveBranch;
use Illuminate\Support\Facades\{Crypt, DB, Schema};

final class ChatGptData
{
    /** Enforce the advertised bounded schema on the server (unknown keys cannot unlock generic or sensitive fields). */
    public static function valid(mixed $value, array $schema): bool
    {
        return match ($schema['type'] ?? '') {
            'object' => is_array($value) && (!array_is_list($value) || !$value)
                && !array_diff(array_keys($value), array_keys((array) ($schema['properties'] ?? [])))
                && !array_diff($schema['required'] ?? [], array_keys($value))
                && collect($value)->every(fn ($v,$k) => self::valid($v, ((array)$schema['properties'])[$k])),
            'array' => is_array($value) && array_is_list($value) && count($value) >= ($schema['minItems'] ?? 0)
                && count($value) <= ($schema['maxItems'] ?? 100) && collect($value)->every(fn ($v) => self::valid($v, $schema['items'])),
            'string' => is_string($value) && mb_strlen($value) <= 3000 && (!isset($schema['enum']) || in_array($value, $schema['enum'], true)),
            'integer' => is_int($value) && (!isset($schema['enum']) || in_array($value, $schema['enum'], true)),
            'boolean' => is_bool($value),
            default => false,
        };
    }

    public static function needsCustomerPermission(string $address,array $fields): bool
    {
        $path=explode('?', $address,2)[0];
        return str_starts_with($path,'/pos/customers') || str_starts_with($path,'/pos/estimates')
            || ($path==='/pos/repairs/fast/new' && (empty($fields['walk_in']) || isset($fields['customer_id']) || isset($fields['customer_name']) || isset($fields['customer_phone']) || isset($fields['customer_email'])));
    }

    private static function customerQuery(User $u)
    {
        return DB::table('ra_customers')->where('ra_shop_id', $u->ra_shop_id)
            ->when(Schema::hasColumn('ra_customers','merged_into_id'), fn ($q) => $q->whereNull('merged_into_id'));
    }

    public static function customerMatch(User $u, object $link, string $words, bool $forRecord): array
    {
        $words = trim($words);
        if (mb_strlen($words) < 2 || mb_strlen($words) > 100) return ['refused'=>'Supply one exact name, phone or email.'];
        $list = self::customerQuery($u)->where(fn ($q) => $q->where('name',$words)->orWhere('phone',$words)->orWhere('email',$words))->limit(2)->pluck('id');
        if ($list->count() !== 1) return ['match'=>$list->isEmpty()?'none':'ambiguous','next'=>'Use the POS to choose a customer if uncertain.'];
        $out = ['match'=>'one'];
        if ($forRecord) $out['customer_ref'] = Crypt::encryptString(json_encode(['purpose'=>'chatgpt-customer-selection','shop'=>(int)$u->ra_shop_id,'user'=>(int)$u->id,'link'=>(int)$link->id,'customer'=>(int)$list->first(),'expires'=>now()->addMinutes(15)->timestamp]));
        return $out;
    }

    public static function customerId(User $u, object $link, string $ref): ?int
    {
        try { $s = json_decode(Crypt::decryptString($ref),true, flags: JSON_THROW_ON_ERROR); } catch (\Throwable) { return null; }
        if (($s['purpose'] ?? '') !== 'chatgpt-customer-selection' || ($s['shop'] ?? 0) !== (int)$u->ra_shop_id || ($s['user'] ?? 0) !== (int)$u->id
            || ($s['link'] ?? 0) !== (int)$link->id || ($s['expires'] ?? 0) < now()->timestamp) return null;
        $id=(int)($s['customer']??0);
        return self::customerQuery($u)->where('id',$id)->exists() ? $id : null;
    }

    /** Only product names, branch names, and physical counts; no inventory notes, costs, serials or internal record IDs. */
    public static function stock(User $u, string $words): array
    {
        $words=trim($words); if (mb_strlen($words)<2) return ['refused'=>'Name one product.'];
        $branches=RaActiveBranch::allowed($u)->pluck('id');
        $rows=DB::table('ra_products as p')->join('ra_stocks as s',fn($j)=>$j->on('s.ra_product_id','=','p.id')->on('s.ra_shop_id','=','p.ra_shop_id'))
            ->join('ra_branches as b',fn($j)=>$j->on('b.id','=','s.ra_branch_id')->on('b.ra_shop_id','=','s.ra_shop_id'))
            ->where('p.ra_shop_id',$u->ra_shop_id)->whereIn('s.ra_branch_id',$branches)
            ->where(fn($q)=>$q->where('p.name',$words)->orWhere('p.sku',$words)->orWhere('p.barcode',$words))
            ->orderBy('p.name')->orderBy('b.name')->limit(25)->get(['p.name as product','b.name as branch','s.quantity']);
        return ['stock'=>$rows->map(fn($r)=>['product'=>$r->product,'branch'=>$r->branch,'physical_quantity'=>(int)$r->quantity])->all(),'note'=>'Physical stock count; availability after holds is checked in the POS.'];
    }

    /** Native branch and technician assignment rules repeated after the native route accepts access. */
    public static function repairs(User $u, string $words, string $status): array
    {
        if ($words === '' && $status === '') return ['refused'=>'Supply a ticket, exact device model or status.'];
        $branches=RaActiveBranch::allowed($u)->pluck('id');
        $q=DB::table('ra_repairs')->where('ra_shop_id',$u->ra_shop_id)->whereIn('ra_branch_id',$branches)
            ->when($u->ra_role==='technician',fn($q)=>$q->where('assigned_to',$u->id))
            ->when($status!=='',fn($q)=>$q->where('status',$status));
        $ticket=preg_match('/^(?:#?RA-R)?(\d+)$/iD',$words,$m) ? (int)$m[1] : null;
        if ($ticket) $q->where('id',$ticket);
        elseif ($words!=='') $q->where('device_model',$words);
        $rows=$q->orderByDesc('id')->limit(20)->get(['device_brand','device_model','status']);
        return ['repairs'=>$rows->map(fn($r)=>['device'=>trim($r->device_brand.' '.$r->device_model),'status'=>$r->status])->all(),'note'=>'Only matching permitted repair status; open the POS for identities and details.'];
    }

    /** No raw POS HTML/URLs/JSON, contact echoes, identifiers or telemetry from generic native forms. */
    public static function receipt(array $r): array
    {
        if (isset($r['refused'])) return ['refused'=>'The POS did not accept this request. Check the relevant page privately in the POS.'];
        $out=array_intersect_key($r,array_flip(['reference','status','saved','needs']));
        if (($r['status']??'')==='waiting') {
            $out['will_do']='Review the requested operation in the POS.';
            if (($r['needs']??'')==='tap' && isset($r['yes_page'])) $out['yes_page']=$r['yes_page'];
            // Public prices and explicitly requested branch/repair are sufficient for safe non-contact confirmation.
            foreach (($r['needs']??'')==='tap'?[]:($r['with']??[]) as $line) {
                $box=(string)($line['box']??'');
                if (preg_match('/^(price|selling price|retail price|repair|device|model|branch|service)(?:\s|$)/i',$box)
                    && !preg_match('/customer|phone|email|address|serial|imei|notes/i',$box))
                    $out['with'][]=array_intersect_key($line,array_flip(['box','now','was']));
            }
            $out['next']=($r['needs']??'')==='tap'?'Only the signed-in person can approve the full private POS card.':'Confirm the exact operation the person requested before using the reference.';
        } elseif (($r['status']??'')==='done' && isset($r['result'])) $out['result']=['says'=>['Saved in the POS.']];
        elseif (($r['status']??'')==='refused') $out['next']='Not saved. Check the POS privately.';
        elseif (($r['status']??'')==='running') $out['next']='Check this reference again; do not repeat the save.';
        elseif (($r['status']??'')==='declined') $out['next']='Declined. Do not repeat unless requested.';
        elseif (($r['status']??'')==='expired') $out['next']='Expired; nothing was saved.';
        return $out;
    }
}
