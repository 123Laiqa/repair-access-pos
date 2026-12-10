<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WebsiteFulfilment
{
    // Royal Mail UK online (standard, unsigned). Sources: royalmail.com/sending/uk/tracked-24 and /tracked-48.
    public const FORMATS=['letter'=>'Large letter, up to 1 kg (35.3 × 25 × 2.5 cm)','small'=>'Small parcel, up to 2 kg (45 × 35 × 16 cm)',
        'medium2'=>'Medium parcel, up to 2 kg','medium10'=>'Medium parcel, up to 10 kg','medium20'=>'Medium parcel, up to 20 kg'];
    public const RATES=['48'=>['letter'=>290,'small'=>375,'medium2'=>570,'medium10'=>755,'medium20'=>1225],
                        '24'=>['letter'=>390,'small'=>480,'medium2'=>675,'medium10'=>880,'medium20'=>1430]];
    public static function tariffs(): array
    {
        $options=[];
        foreach(self::RATES as $service=>$formats) foreach($formats as $format=>$pence) {
            $options[$service.'-'.$format]=['name'=>'Royal Mail Tracked '.$service,'format'=>self::FORMATS[$format],'fee'=>$pence,
                'estimate'=>$service==24?'Next working day delivery aim':'2–3 working day delivery aim'];
        }
        return $options;
    }

    public static function settings(int $shop): ?object
    {
        return DB::table('ra_website_fulfilment')->where('ra_shop_id',$shop)->first();
    }

    // Legacy or malformed policy values become an empty list, never "all products" (storefront relies on arrays).
    public static function idList($json): array
    {
        $v = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($v) || !array_is_list($v)) return [];
        return array_values(array_unique(array_map('intval', array_filter($v, fn ($x) => is_int($x) || (is_string($x) && ctype_digit($x))))));
    }

    public static function stringList($json): array
    {
        $v = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($v) || !array_is_list($v)) return [];
        return array_values(array_filter(array_map(fn ($x) => is_string($x) ? strtoupper(trim($x)) : '', $v), 'strlen'));
    }

    public const CHANNELS = ['buy', 'accessories'];

    /**
     * Per-channel website methods. A shop without saved channel settings keeps the existing behaviour:
     * collection on, Royal Mail as the delivery switch says, fee payer from "free delivery".
     */
    public static function channels(?object $row): array
    {
        $saved = $row && is_string($row->channel_methods ?? null) ? json_decode($row->channel_methods, true) : null;
        $out = [];
        foreach (self::CHANNELS as $ch) {
            $c = is_array($saved[$ch] ?? null) ? $saved[$ch] : null;
            $out[$ch] = $c === null
                ? ['collection' => true, 'standard' => (bool) ($row?->enabled), 'payer' => $row?->free_delivery ? 'shop' : 'customer']
                : ['collection' => ($c['collection'] ?? true) === true, 'standard' => ($c['standard'] ?? false) === true,
                   'payer' => ($c['payer'] ?? 'customer') === 'shop' ? 'shop' : 'customer'];
        }
        return $out;
    }

    /** Sell to Us by post. Off unless the shop switched it on; the fee is never shown when the shop pays. */
    public static function sellPostal(?object $row): array
    {
        $v = $row && is_string($row->sell_postal ?? null) ? json_decode($row->sell_postal, true) : null;
        $v = is_array($v) ? $v : [];
        return ['enabled' => ($v['enabled'] ?? false) === true, 'payer' => ($v['payer'] ?? 'shop') === 'customer' ? 'customer' : 'shop',
            'fee_pence' => max(0, (int) ($v['fee_pence'] ?? 0)), 'eta' => mb_substr(trim((string) ($v['eta'] ?? '')), 0, 120),
            'branch' => (int) ($v['branch'] ?? 0)];
    }

    /** Customer fee and shop cost for one shared parcel holding lines from these channels. */
    public static function parcelCharge(array $policy, array $channels): array
    {
        $shopPays = $channels !== [] && collect($channels)->every(fn ($ch) => ($policy['channels'][$ch]['payer'] ?? 'customer') === 'shop');
        return $shopPays ? ['customer' => 0, 'shop' => $policy['tariff_fee'], 'payer' => 'shop']
            : ['customer' => $policy['tariff_fee'], 'shop' => 0, 'payer' => 'customer'];
    }

    public static function profile(int $shop): array
    {
        $row=self::settings($shop);
        $channels=self::channels($row);
        $profile=['delivery'=>null,'tradeDisabled'=>$row ? self::idList($row->trade_disabled) : [],
            'channels'=>array_map(fn($c)=>['collection'=>$c['collection'],'standard'=>false,'feePayer'=>$c['payer']],$channels),
            'sellPostal'=>null];
        $sell=self::sellPostal($row);
        $branchOk=fn($id)=>$id && DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$id)->where('is_active',true)->whereNull('deleted_at')->exists();
        $sellBranch=$sell['branch'] ?: (int)($row?->dispatch_branch_id);
        if ($sell['enabled'] && $branchOk($sellBranch) && !in_array($sellBranch,$profile['tradeDisabled'],true)) {
            // Shop-paid postage: no price at all reaches the website.
            $profile['sellPostal']=['service'=>'Royal Mail','eta'=>$sell['eta'],'feePayer'=>$sell['payer'],
                'feePence'=>$sell['payer']==='customer'?$sell['fee_pence']:null,'settlement'=>$sell['payer']==='customer'?'deducted_from_payout':null];
        }
        $anyStandard=$channels['buy']['standard'] || $channels['accessories']['standard'];
        if (!$row || !$anyStandard || !$branchOk((int)$row->dispatch_branch_id)) return $profile;
        $rate=self::tariffs()[$row->tariff]??null;
        if (!$rate) return $profile;
        $customerPaid=collect($channels)->contains(fn($c)=>$c['standard'] && $c['payer']==='customer');
        if ($customerPaid && !DB::table('ra_products')->where('id',$row->postage_product_id)->where('ra_shop_id',$shop)
            ->where('is_active',true)->where('serialized',false)->where('publish_website',false)->exists()) return $profile;
        foreach ($channels as $ch=>$c) $profile['channels'][$ch]['standard']=$c['standard'];
        // "fee" stays the customer charge for older storefronts: 0 only when every delivering channel is shop-paid.
        $profile['delivery']=['branch'=>(int)$row->dispatch_branch_id,'fee'=>$customerPaid?$rate['fee']:0,'tariff_fee'=>$rate['fee'],
            'estimate'=>$rate['estimate'].' after posting, subject to postcode','service'=>$rate['name'],'format'=>$rate['format'],
            'limit'=>(int)$row->parcel_limit,'excluded'=>self::stringList($row->excluded_areas),'all'=>(bool)$row->all_products,
            'products'=>self::idList($row->products),'postage'=>$customerPaid?(int)$row->postage_product_id:null,'channels'=>$channels];
        return $profile;
    }

    public static function postcode(string $input, array $excluded): string
    {
        $code=strtoupper(preg_replace('/\s+/','',trim($input)));
        if (!preg_match('/^(?:GIR0AA|[A-PR-UWYZ][A-HK-Y]?[0-9][0-9A-Z]?[0-9][ABD-HJLNP-UW-Z]{2})$/D',$code))
            throw ValidationException::withMessages(['postcode'=>'Enter a valid UK postcode.']);
        $out=substr($code,0,-3);
        preg_match('/^[A-Z]+/',$out,$match);
        if (in_array($match[0],['JE','GY','IM'],true) || in_array($match[0],$excluded,true) || in_array($out,$excluded,true))
            throw ValidationException::withMessages(['postcode'=>'Delivery is unavailable for this postcode.']);
        return $out.' '.substr($code,-3);
    }
}
