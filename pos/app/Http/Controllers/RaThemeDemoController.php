<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use Illuminate\Http\Request;

/**
 * Public live demos of Theme Shop designs (brief 14 Dec 03:48). Sample data only: no shop records are read and
 * nothing can be ordered, booked, paid for or sent. On staging the demo host is "<slug>.<demo_domain>" when set.
 */
final class RaThemeDemoController extends Controller
{
    public const API = '/theme-demo/api';

    private function on(): void
    {
        abort_unless(RaThemeShop::enabled(), 404);
    }

    public function show(Request $r, string $slug, string $version)
    {
        $this->on();
        $t = RaStorefrontThemes::find($slug, $version);
        $listed = RaThemeShop::catalogue()[$slug] ?? null;
        abort_unless($t && $listed && RaStorefrontThemes::template($t) !== null, 404);
        $nonce = base64_encode(random_bytes(24));
        $api = self::API;
        // Parts supplier designs show the trade Parts page with sample parts (read-only in a demo).
        // Each shop type's demo shows only its own sections (e.g. Accessories & Parts); parts designs add sample parts.
        $sections = RaThemeShop::demoSections($listed);
        $parts = in_array('parts', $sections ?? [], true);
        $html = RaDedicatedStorefrontController::fill((string) RaStorefrontThemes::template($t), RaThemeShop::sampleFields($parts, $sections), $nonce, '');
        $html = strtr($html, [
            "'/shop-catalogue.php'" => "'$api/shop-catalogue.php".($parts ? '?parts=1' : '')."'",
            "'/shop-request.php'" => "'$api/blocked'",
            "'/shop-postcode.php?postcode='" => "'$api/blocked?postcode='",
            "'/storefront/account/repair-quotations'" => "'$api/blocked'",
            "'/storefront/account/'+" => "'$api/account/'+",
            'src="/retail-account.js' => 'src="'.$api.'/retail-account.js',
        ]);
        $banner = '<div role="note" style="position:fixed;z-index:9999;left:0;right:0;bottom:0;background:#e8f1ff;color:#123a6b;font:13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 10px;border-top:1px solid #c5d9f5">'
            .'Live demo of “'.e($t['name']).'” with sample products and prices. Nothing here can be ordered, booked or paid for.</div>';
        $html = preg_replace('~<body([^>]*)>~', '<body$1>'.$banner, $html, 1);
        $html = preg_replace('~<head([^>]*)>~', '<head$1><meta name="robots" content="noindex,nofollow">', $html, 1);
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store')->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'same-origin')
            ->header('Content-Security-Policy', "script-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; object-src 'none'");
    }

    public function catalogue(Request $r)
    {
        $this->on();
        if ($r->query('times') === '1') {
            // Sample opening hours for the demo shop: Monday to Saturday, 9 to 5.
            $day = \Carbon\Carbon::now('Europe/London')->startOfDay();
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $r->query('from'))) $day = \Carbon\Carbon::parse((string) $r->query('from'), 'Europe/London');
            $times = array_map(fn ($i) => sprintf('%02d:%02d', 9 + intdiv($i, 2), $i % 2 * 30), range(0, 15));
            $days = [];
            for ($i = 0; $i < 7; $i++, $day->addDay()) $days[$day->format('Y-m-d')] = $day->isSunday() || $day->isToday() ? [] : $times;
            return response()->json(['hours' => true, 'days' => $days])->header('Cache-Control', 'no-store');
        }
        $parts = $r->query('parts') === '1';
        return response()->json(['items' => RaThemeShop::sampleItems($parts), 'homeSections' => [], 'shop' => RaThemeShop::sampleFields($parts)['profile']])
            ->header('Cache-Control', 'no-store');
    }

    /** Demos and private previews have no customer accounts: always signed out, and everything else is refused. */
    public function account(Request $r, string $path)
    {
        $this->on();
        if ($r->isMethod('get') && $path === 'session') {
            return response()->json(['signed_in' => false, 'csrf' => ''])->header('Cache-Control', 'no-store');
        }
        return $this->blocked();
    }

    public function blocked()
    {
        $this->on();
        return response()->json(['error' => 'This is a demo with sample data. Orders, bookings and requests are switched off.', 'preview' => true], 403);
    }

    /**
     * Demo stand-in for retail-account.js: customer accounts are off, and the Parts page lists the sample parts
     * read-only (no sign-in, trade application or ordering). Every value is written with textContent.
     */
    public function accountScript()
    {
        $this->on();
        $js = <<<'JS'
/* Customer accounts are not available in demos. */
(() => {
  if (customElements.get('retail-trade')) return;
  const gbp = v => new Intl.NumberFormat('en-GB',{style:'currency',currency:'GBP'}).format(Number(v)||0);
  const el = (tag, text, attrs) => { const n = document.createElement(tag); if (text != null) n.textContent = String(text);
    for (const [k,v] of Object.entries(attrs||{})) n.setAttribute(k, v); return n; };
  class DemoTrade extends HTMLElement {
    connectedCallback() {
      const parts = Array.isArray(window.raPartsCatalogue) ? window.raPartsCatalogue : [];
      const head = el('div', null, {class:'pagehead'});
      head.append(el('h1','Parts'), el('p','Replacement parts for repairers and trade customers. Trade accounts see their own prices excluding VAT.'));
      const box = el('section', null, {class:'card stack'});
      box.append(el('h2','Parts in stock'));
      const search = el('input', null, {type:'search', placeholder:'Search parts or models', 'aria-label':'Search parts'});
      const list = el('ul', null, {class:'stack', 'data-parts':''});
      const draw = () => {
        const q = search.value.trim().toLowerCase(); list.replaceChildren();
        for (const p of parts) {
          if (q && ![p.name, p.cat, ...(p.models||[])].join(' ').toLowerCase().includes(q)) continue;
          const li = el('li'); li.append(el('b', p.name), document.createTextNode(' · '+gbp(p.price)+' inc VAT'));
          if (Array.isArray(p.models) && p.models.length) li.append(el('small',' · Fits '+p.models.join(', ')));
          list.append(li);
        }
        if (!list.children.length) list.append(el('li', parts.length ? 'No parts match your search.' : 'No parts are listed online at the moment.'));
      };
      search.oninput = draw;
      box.append(search, list); draw();
      const account = el('section', null, {class:'card stack'});
      account.append(el('h2','Trade account'), el('p','In this demo, trade accounts, trade prices and ordering are switched off.'));
      this.replaceChildren(head, box, account);
    }
  }
  customElements.define('retail-trade', DemoTrade);
})();
JS;
        return response($js, 200, ['Content-Type' => 'application/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }
}
