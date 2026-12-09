<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Schema};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class StorefrontInvoiceNotice
{
    public const TABLE = 'ra_storefront_invoice_notices';

    private static function source(int $shop, int $order): ?array
    {
        $receipt = DB::table('ra_storefront_requests as r')
            ->join('ra_shops as s', 's.id', '=', 'r.ra_shop_id')
            ->join('ra_branches as b', function ($join) {
                $join->on('b.id', '=', 'r.ra_branch_id')->on('b.ra_shop_id', '=', 'r.ra_shop_id');
            })
            ->where('r.ra_shop_id', $shop)->where('r.id', $order)->where('r.kind', 'buy')
            ->where('r.status', 'collected')->where('s.status', 'approved')
            ->where('b.is_active', true)->whereNull('b.deleted_at')
            ->first(['r.reference','r.customer_email','r.ra_branch_id','r.details']);
        if (!$receipt || !filter_var($receipt->customer_email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $sale = json_decode($receipt->details, true)['collection_sale_id'] ?? null;
        if (!is_int($sale) || DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)
            ->where('kind', 'buy')->where('details->collection_sale_id', $sale)->count() !== 1) {
            return null;
        }
        $digest = DB::table('ra_retail_sale_documents as d')
            ->join('ra_sales as s', function ($join) {
                $join->on('s.id', '=', 'd.ra_sale_id')->on('s.ra_shop_id', '=', 'd.ra_shop_id')
                    ->on('s.ra_branch_id', '=', 'd.ra_branch_id');
            })->where('d.ra_shop_id', $shop)->where('d.ra_branch_id', $receipt->ra_branch_id)
            ->where('d.ra_sale_id', $sale)->value('d.snapshot_sha256');
        if (!$digest) {
            return null;
        }
        try {
            $document = app(RaRetailDocuments::class)->saleForDisplay($shop, $sale);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) {
                throw $error;
            }
            return null;
        }
        if ($document['source'] !== 'issued_snapshot') {
            return null;
        }
        return ['receipt'=>$receipt, 'sale'=>$sale, 'digest'=>$digest, 'document'=>$document];
    }

    public static function queue(int $shop, int $order): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        $template = WebsiteReceiptPreferences::forDelivery($shop, 'invoice');
        if (!$template['enabled'] || !($source = self::source($shop, $order))) {
            return;
        }
        $document = $source['document'];
        $receipt = $source['receipt'];
        $pence = $document['totals']['gross_pence'];
        $total = sprintf('£%d.%02d', intdiv($pence, 100), $pence % 100);
        $number = $document['document_number'];
        $body = "{$document['seller']['name']} issued invoice {$number} for order {$receipt->reference}. Invoice total: {$total}.";
        if ($template['message'] !== '') {
            $body .= "\n\n".$template['message'];
        }
        DB::table(self::TABLE)->insert([
            'ra_shop_id'=>$shop, 'request_id'=>$order, 'sale_id'=>$source['sale'],
            'document_sha256'=>$source['digest'], 'recipient'=>$receipt->customer_email,
            'subject'=>trim($template['subject_prefix'].' Invoice '.$number), 'body'=>$body,
            'status'=>'pending', 'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    public static function deliver(int $shop, int $order): string
    {
        $entry = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('request_id', $order);
        return StorefrontNoticeDelivery::deliver($entry, static function ($notice) use ($shop, $order) {
            if (!WebsiteReceiptPreferences::forDelivery($shop, 'invoice')['enabled']) {
                return false;
            }
            $source = self::source($shop, $order);
            return $source && $source['sale'] === (int) $notice->sale_id
                && $source['receipt']->customer_email === $notice->recipient
                && hash_equals($source['digest'], $notice->document_sha256);
        });
    }
}
