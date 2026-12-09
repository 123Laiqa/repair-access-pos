<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * HTTPS-only origin behind shop-branded POS addresses.
 * Signed requests (X-RA-Site/X-RA-Ts/X-RA-Sig from a shop's forwarder) are served as that shop's address;
 * unsigned requests keep the original single-site behaviour for PUBLIC_HOST.
 */
final class RaStaffPortalOrigin
{
    public const UPSTREAM_HOST = 'pos-origin.phonelabsburnley.co.uk';
    public const PUBLIC_HOST = 'pos.phonefixzone.uk'; // original single site, served without a signature

    private static ?string $host = null;
    private static ?object $site = null;

    /** The public address of the request being served through this origin. */
    public static function publicHost(): string
    {
        return self::$host ?? self::PUBLIC_HOST;
    }

    /** The registered frontend site for this request, or null on the legacy unsigned path. */
    public static function site(): ?object
    {
        return self::$site;
    }

    public static function matches(Request $request): bool
    {
        $host = strtolower((string) $request->headers->get('host'));
        return $host === self::UPSTREAM_HOST || $host === self::UPSTREAM_HOST.':443';
    }

    public static function serve(Request $request, Closure $next): Response
    {
        // Authenticate the origin by its provisioned virtual host, never by forwarded-host input.
        // The front controller and TLS edge also check this same origin.
        $scheme = strtolower((string) $request->server->get('HTTPS'));
        abort_unless(in_array($scheme, ['on', '1'], true), 404);

        $site = RaFrontendSites::fromSignedRequest($request);
        abort_unless($site !== null || RaFrontendSites::legacyUnsignedAllowed(), 404);
        $public = $site !== null ? $site->host : self::PUBLIC_HOST;
        $clientIp = $site !== null ? RaFrontendSites::clientIp($request) : null;

        $request->attributes->set(RaDedicatedStorefront::ORIGIN, true);
        $keys = ['HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS', 'REQUEST_SCHEME', 'REMOTE_ADDR'];
        $server = [];
        foreach ($keys as $key) {
            $server[$key] = $request->server->get($key);
        }
        $headers = [];
        foreach (['host', 'forwarded', 'x-forwarded-host', 'x-forwarded-proto', 'x-forwarded-port', 'x-forwarded-prefix',
                     'x-ra-site', 'x-ra-ts', 'x-ra-sig', 'x-ra-client-ip'] as $key) {
            $headers[$key] = $request->headers->all($key);
            $request->headers->remove($key);
        }
        $request->headers->set('host', $public);
        $request->server->set('HTTP_HOST', $public);
        $request->server->set('SERVER_NAME', $public);
        $request->server->set('SERVER_PORT', '443');
        $request->server->set('HTTPS', 'on');
        $request->server->set('REQUEST_SCHEME', 'https');
        if ($clientIp !== null) {
            // The forwarder signed the visitor's address; use it for throttling and audit instead of the forwarder's.
            $request->server->set('REMOTE_ADDR', $clientIp);
        }
        // The local public disk builds asset URLs from APP_URL even during a web request.
        $diskUrl = config('filesystems.disks.public.url');
        $localPublicDisk = config('filesystems.disks.public.driver') === 'local';
        if ($localPublicDisk) {
            config()->set('filesystems.disks.public.url', 'https://'.$public.'/storage');
            app('filesystem')->forgetDisk('public');
        }
        $finder = app('view')->getFinder();
        $viewPaths = method_exists($finder, 'getPaths') ? $finder->getPaths() : null;
        if ($site !== null && $viewPaths !== null && is_dir(RaFrontendSites::overrideDir($site))) {
            $finder->setPaths(array_merge([RaFrontendSites::overrideDir($site)], $viewPaths));
            $finder->flush();
        }
        $priorHost = self::$host;
        $priorSite = self::$site;
        self::$host = $public;
        self::$site = $site;
        $urls = app('url');
        $urls->setRequest($request);
        try {
            try {
                $response = $next($request);
            } catch (Throwable $e) {
                // Render any exception not already handled by Laravel's router before restoring the wire host.
                $handler = app(ExceptionHandler::class);
                $handler->report($e);
                $response = $handler->render($request, $e);
            }
            $response->headers->set('X-Repair-Access-Portal', $request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true ? 'storefront' : 'staff');
            return $response;
        } finally {
            self::$host = $priorHost;
            self::$site = $priorSite;
            if ($viewPaths !== null && $finder->getPaths() !== $viewPaths) {
                $finder->setPaths($viewPaths);
                $finder->flush();
            }
            if ($localPublicDisk) {
                config()->set('filesystems.disks.public.url', $diskUrl);
                app('filesystem')->forgetDisk('public');
            }
            foreach ($headers as $key => $values) {
                $request->headers->remove($key);
                if ($values !== []) {
                    $request->headers->set($key, $values);
                }
            }
            foreach ($server as $key => $value) {
                if ($value === null) {
                    $request->server->remove($key);
                } else {
                    $request->server->set($key, $value);
                }
            }
            $urls->setRequest($request);
        }
    }
}
