<?php
namespace App\Http\Controllers;

use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;

class RaW126CatalogueApiController extends Controller
{
    private function response(array $payload, int $status = 200)
    {
        return response()->json($payload, $status)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, string $resource)
    {
        $definitions = [
            'categories' => ['ra_catalog_categories', ['id','parent_id','name','channel','active'], 'active'],
            'device-types' => ['ra_device_types', ['id','name'], null],
            'brands' => ['ra_device_brands', ['id','device_type_id','name'], null],
            'series' => ['ra_device_series', ['id','device_brand_id','name'], null],
            'models' => ['ra_catalog_devices', ['id','category_id','device_type_id','device_brand_id','series_id','brand','model','device_type','active'], 'active'],
            'repair-types' => ['ra_catalog_repair_types', ['id','device_id','category_id','name','price_pence','active'], 'active'],
            'services' => ['ra_repair_services', ['id','device_id','category_id','device_brand','device_model','repair_name','model_key','repair_key','price_pence','is_active'], 'is_active'],
        ];
        if (!isset($definitions[$resource])) return $this->response(['error'=>'Not found'], 404);
        if (!Schema::hasTable('ra_api_clients') || !Schema::hasTable('ra_shops')) return $this->response(['error'=>'API unavailable'],503);
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D', $token)) return $this->response(['error'=>'Unauthorized'],401);
        $hash = hash('sha256', $token);
        $client = DB::table('ra_api_clients')->where('token_hash',$hash)->whereNull('revoked_at')->where('scope','catalogue:read')->first();
        if (!$client) return $this->response(['error'=>'Unauthorized'],401);
        $ip = (string) $request->ip();
        $key = 'w126:catalogue:'.hash('sha256',$client->id.'|'.$ip);
        if (RateLimiter::tooManyAttempts($key,120)) return $this->response(['error'=>'Too many requests'],429);
        RateLimiter::hit($key,60);
        if (!DB::table('ra_shops')->where('id',$client->ra_shop_id)->where('status','approved')->exists()) return $this->response(['error'=>'Forbidden'],403);
        if (!RaShopFeatures::allows((int) $client->ra_shop_id, 'catalogue-api')) {
            return $this->response(['error' => 'Catalogue API access is turned off for this shop'], 403);
        }
        [$table,$fields,$active] = $definitions[$resource];
        if (!Schema::hasTable($table)) return $this->response(['error'=>'API unavailable'],503);
        $query = DB::table($table)->where('ra_shop_id',$client->ra_shop_id);
        if ($active !== null) $query->where($active,1);
        // Branch-scoped keys are intentionally rejected: catalogue tables are shop-scoped only.
        if ($client->ra_branch_id !== null) return $this->response(['error'=>'Forbidden'],403);
        if ($resource === 'brands' && $request->filled('device_type_id')) {
            $id = filter_var($request->query('device_type_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id === false) return $this->response(['error'=>'Invalid device_type_id'],422);
            $query->where('device_type_id',$id);
        }
        if (in_array($resource, ['models','series'], true)) {
            foreach (($resource === 'series' ? ['device_brand_id'] : ['category_id','device_type_id','device_brand_id','series_id']) as $filter) {
                if ($request->filled($filter)) {
                    $id=filter_var($request->query($filter),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                    if ($id===false) return $this->response(['error'=>'Invalid '.$filter],422);
                    $query->where($filter,$id);
                }
            }
        }
        if ($resource === 'repair-types' && $request->filled('device_id')) {
            $id=filter_var($request->query('device_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id===false) return $this->response(['error'=>'Invalid device_id'],422);
            $query->where('device_id',$id);
        }
        if ($resource === 'services' && $request->filled('category_id')) {
            $id=filter_var($request->query('category_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id===false) return $this->response(['error'=>'Invalid category_id'],422);
            $query->where('category_id',$id);
        }
        $rows=$query->orderBy('id')->limit(501)->get($fields);
        if ($rows->count()>500) return $this->response(['error'=>'Result limit exceeded; narrow the query'],422);
        return $this->response(['data'=>$rows,'meta'=>['count'=>$rows->count(),'currency'=>'GBP','price_unit'=>'pence']]);
    }
}
