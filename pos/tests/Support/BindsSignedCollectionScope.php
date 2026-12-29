<?php

namespace Tests\Support;

use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Direct service tests simulate only the middleware-authenticated context; signed HTTP tests exercise real verification. */
trait BindsSignedCollectionScope
{
    private function collectionScope(?string $host): void
    {
        $site = $host !== null ? DB::table('ra_frontend_sites')->where('host', $host)->first() : null;
        (new \ReflectionProperty(RaStaffPortalOrigin::class, 'site'))->setValue(null, $site);
        if (!$host) return;
        $r = Request::create('https://'.$host.'/');
        $r->attributes->set(RaDedicatedStorefront::ORIGIN, true);
        $r->attributes->set(RaDedicatedStorefront::CUSTOMER, true);
        $this->app->instance('request', $r);
    }
}
