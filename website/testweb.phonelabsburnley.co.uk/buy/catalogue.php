<?php
use Illuminate\Support\Facades\DB;
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');
try {
require '/home/phonelabs/repair-access/vendor/autoload.php';
$app=require '/home/phonelabs/repair-access/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$list=DB::table('ra_products as p')->join('ra_catalog_product_details as d','d.product_id','=','p.id')->join('ra_catalog_devices as m','m.id','=','d.device_id')->join('ra_device_types as t','t.id','=','m.device_type_id')->join('ra_device_brands as b','b.id','=','m.device_brand_id')->join('ra_stocks as s','s.ra_product_id','=','p.id')->join('ra_branches as br','br.id','=','s.ra_branch_id')->join('ra_catalog_categories as c','c.id','=','d.category_id')->where('s.ra_branch_id',4)->where('s.quantity','>',0)->where('p.publish_website',1)->where('p.is_active',1)->where('m.active',1)->where('c.active',1)->where('br.is_active',1)->where('d.channel','buy');
foreach(['p','d','m','t','b','s','br','c'] as $alias)$list->where($alias.'.ra_shop_id',3);
$rows=[];foreach($list->orderBy('p.id')->get(['p.id','p.name','p.price_pence','m.model','b.name as brand','t.name as category','s.quantity','d.condition','d.storage_gb','d.colour']) as $r){$rows[]=['id'=>'pos-'.$r->id,'name'=>$r->name,'model'=>$r->model,'brand'=>$r->brand,'category'=>$r->category,'stock'=>(int)$r->quantity,'price'=>$r->price_pence/100,'storage'=>$r->storage_gb.'GB','colour'=>$r->colour,'condition'=>$r->condition,'kind'=>'buy','art'=>$r->category==='Tablets'?'tablet':'phone'];}
echo 'P.push(...'.json_encode($rows,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).');';
echo 'NAV.buy=Object.fromEntries([...new Set(P.map(p=>p.category))].map(c=>[c,[...new Set(P.filter(p=>p.category===c).map(p=>p.brand))]]));';
} catch(Throwable $error){error_log('Repair Access storefront feed unavailable');http_response_code(503);}

