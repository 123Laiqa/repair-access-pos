<?php

namespace App\Http\Controllers;

use App\Support\RaPortalHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class RaStaffPublishedCatalogueImageController extends Controller
{
    public function __invoke(Request $request, int $shop, string $kind, string $filename): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($request->attributes->get(RaPortalHosts::REQUEST_KEY) === RaPortalHosts::STAFF
            && $user && RaPortalHosts::allowsActor(RaPortalHosts::STAFF, $user)
            && (int) $user->ra_shop_id === $shop
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 404);

        $base = realpath(Storage::disk('public')->path('repair-access/catalogue/'.$shop));
        $path = $base === false ? false : realpath($base.'/'.$kind.'/'.$filename);
        abort_unless($path && $path === $base.'/'.$kind.'/'.$filename && is_file($path) && is_readable($path), 404);
        $types = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];
        $type = $types[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? null;
        abort_unless($type && (new \finfo(FILEINFO_MIME_TYPE))->file($path) === $type, 404);
        return response()->file($path, ['Content-Type'=>$type, 'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff']);
    }
}
