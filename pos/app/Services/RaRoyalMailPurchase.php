<?php
namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class RaRoyalMailPurchase
{
    private const API = 'https://api.parcel.royalmail.com/api/v1/orders';
    private const UNCERTAIN = 'Check Royal Mail for this reference before sending again.';

    private function http(string $key)
    {
        return Http::acceptJson()->withHeaders(['Authorization'=>$key])->withoutRedirecting()->connectTimeout(4)->timeout(12);
    }

    public function export(string $key, string $reference, object $sale, array $input, array $service, array $totals): array
    {
        $order = [
            'orderReference'=>$reference, 'orderDate'=>Carbon::parse($sale->created_at)->toIso8601String(),
            'recipient'=>['address'=>['fullName'=>$input['recipient'],'addressLine1'=>$input['address_line1'],
                'city'=>$input['city'],'postcode'=>$input['postcode'],'countryCode'=>'GBR']],
            'subtotal'=>$totals['customer_net_pence']/100, 'orderTax'=>$totals['customer_vat_pence']/100,
            'shippingCostCharged'=>0, 'total'=>$totals['gross_pence']/100, 'currencyCode'=>'GBP',
            'packages'=>[['weightInGrams'=>(int) $input['weight'],'packageFormatIdentifier'=>$input['format']]],
            'postageDetails'=>['shippingAccountName'=>$service['account'],'serviceCode'=>$service['code'],
                'receiveEmailNotification'=>false,'receiveSmsNotification'=>false],
        ];
        if (!empty($input['address_line2'])) $order['recipient']['address']['addressLine2']=$input['address_line2'];
        try {
            $response=$this->http($key)->post(self::API, ['items'=>[$order]]);
        } catch (ConnectionException) {
            return ['status'=>'check_required', 'last_issue'=>self::UNCERTAIN];
        }
        if (in_array($response->status(), [400,401,403,422,429], true)) {
            return ['status'=>'rejected','last_issue'=>match($response->status()){
                401,403=>'Royal Mail rejected this connection. Ask the shop owner to reconnect.',
                429=>'Royal Mail is busy. Wait one minute then retry.',
                default=>'Royal Mail rejected the order details. Review the address, parcel and service then retry.',
            }];
        }
        if ($response->ok()) {
            $rows=$response->json('createdOrders');
            if (is_array($rows) && count($rows)===1 && is_array($rows[0]??null)) {
                $data=$this->identity($rows[0], $reference, null);
                if ($data) return $data;
            }
            if ($response->json('successCount')===0 && $response->json('errorsCount')===1 && $rows===[] && count((array)$response->json('failedOrders'))===1) {
                return ['status'=>'rejected','last_issue'=>'Royal Mail declined this order. Review the details before sending again.'];
            }
        }
        return ['status'=>'check_required', 'last_issue'=>self::UNCERTAIN];
    }

    public function lookup(string $key, object $shipment): array
    {
        $identifier=$shipment->provider_order_id ?: rawurlencode('"'.$shipment->reference.'"');
        try {
            $response=$this->http($key)->get(self::API.'/'.$identifier);
        } catch (ConnectionException) {
            return ['last_issue'=>'Could not contact Royal Mail. Check again later.'];
        }
        $rows=$response->json();
        if ($response->ok() && is_array($rows) && count($rows)===1 && is_array($rows[0]??null)) {
            $result=$this->identity($rows[0], $shipment->reference, $shipment->provider_order_id);
            if ($result) return $result;
        }
        return ['last_issue'=>'Royal Mail could not confirm a matching order. Check the account and reference before retrying.'];
    }

    public function label(string $key, object $shipment): string
    {
        // Recheck the reference under the current account, including after key rotation.
        $matched = $this->lookup($key, $shipment);
        if (($matched['provider_order_id'] ?? null) !== (int) $shipment->provider_order_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['postage'=>'The connected account could not confirm this sale’s postal order.']);
        }
        try {
            $response = $this->http($key)->accept('application/pdf')
                ->get(self::API.'/'.$shipment->provider_order_id.'/label', ['documentType'=>'postageLabel','includeReturnsLabel'=>'false']);
        } catch (ConnectionException) {
            throw \Illuminate\Validation\ValidationException::withMessages(['postage'=>'Royal Mail could not be reached. Try downloading again.']);
        }
        if (!$response->ok()) {
            $message = match($response->status()){
                403 => 'API label downloads require an eligible Royal Mail Online Business Account.',
                400,404 => 'The label is unavailable. Open this order in Click & Drop and check whether its postage label is ready.',
                default => 'Royal Mail could not return this label. Try again later.',
            };
            throw \Illuminate\Validation\ValidationException::withMessages(['postage'=>$message]);
        }
        $bytes = $response->body();
        $type = strtolower(trim(explode(';', $response->header('Content-Type') ?? '')[0]));
        if ($type !== 'application/pdf' || !str_starts_with($bytes, '%PDF-') || !str_contains(substr($bytes, -1024), '%%EOF')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['postage'=>'Royal Mail did not return a complete PDF label.']);
        }
        return $bytes;
    }

    private function identity(array $row, string $reference, ?int $known): array
    {
        $id=$row['orderIdentifier']??null;
        if (!is_int($id) || $id<1 || ($known && $id!==$known) || ($row['orderReference']??null)!==$reference) return [];
        $result=['status'=>'exported','provider_order_id'=>$id,'last_issue'=>null];
        $tracking=$row['trackingNumber']??null;
        if (is_string($tracking) && $tracking!=='' && strlen($tracking)<=100) $result['tracking_number']=$tracking;
        $when=$row['shippedOn']??null;
        if (is_string($when) && preg_match('/^\d{4}-\d\d-\d\dT/', $when)) {
            try { $result['provider_shipped_at']=Carbon::parse($when)->setTimezone(config('app.timezone'))->toDateTimeString(); }
            catch (\Exception) { /* Keep the last usable dispatch time. */ }
        }
        return $result;
    }
}
