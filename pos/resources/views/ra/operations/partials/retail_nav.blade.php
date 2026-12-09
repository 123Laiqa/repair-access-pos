@php
    $retailActive = $active ?? '';
    $retailFlags = \App\Support\RaShopFeatures::states((int)auth()->user()->ra_shop_id);
    $retailTasks = [
        ['sell', 'Sell', 'ra.checkout'],
        ['sales', 'Sales & receipts', 'ra.invoices.index'],
        ['returns', 'Returns', 'ra.returns.index'],
        ['till', 'Till', 'ra.financial'],
        ['reports', 'Reports', 'ra.reports'],
    ];
    $featureOf = ['sell' => 'retail-checkout', 'sales' => 'retail-checkout', 'returns' => 'retail-returns', 'till' => 'retail-till', 'reports' => 'retail-till'];
    $retailTasks = array_values(array_filter($retailTasks, fn($task) => $retailFlags[$featureOf[$task[0]]]['enabled'] ?? false));
    if (!in_array(auth()->user()?->ra_role, ['owner', 'manager'], true)) {
        $retailTasks = array_filter($retailTasks, fn ($task) => $task[0] !== 'reports');
    }
@endphp
<style>
    .retail-nav{display:flex;gap:7px;flex-wrap:wrap;margin:0 0 24px;padding:7px;border:1px solid #dce8f4;border-radius:13px;background:#fff}
    .retail-nav a{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:9px 17px;border-radius:9px;color:#476078;font-weight:750}
    .retail-nav a:hover{background:#edf5ff}.retail-nav a[aria-current="page"]{background:#2583eb;color:#fff}
    .retail-intro,.retail-muted{color:#60758c}.retail-intro{margin:0 0 18px;max-width:72ch}
    .retail-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:16px 0 22px}
    .retail-stat{min-width:0;border:1px solid #dce8f4;border-radius:12px;background:#f8fbff;padding:16px}
    .retail-stat span{display:block;color:#60758c;font-size:12px;font-weight:700}.retail-stat strong{display:block;color:#122c49;font-size:24px;margin-top:5px;overflow-wrap:anywhere}
    .retail-details{border:1px solid #dce8f4;border-radius:12px;background:#fff;padding:14px 17px;margin:15px 0}
    .retail-details>summary{cursor:pointer;color:#213c59;font-weight:750;min-height:24px}.retail-details[open]>summary{margin-bottom:16px}
    .retail-warning{border:1px solid #f0cc82;border-left:4px solid #cb891b;border-radius:10px;background:#fff8e8;color:#704b10;padding:14px 17px;margin:15px 0}
    .retail-warning p:last-child{margin-bottom:0}.retail-warning ul{margin:8px 0 0;padding-left:22px}
    .retail-actions{display:flex;gap:9px;align-items:center;flex-wrap:wrap;margin-top:14px}.retail-empty{padding:18px;background:#f8fbff;border:1px solid #e3eaf2;border-radius:10px;color:#60758c}
    .retail-step-list{display:flex;gap:12px;flex-wrap:wrap;list-style:none;padding:0;margin:0 0 20px;counter-reset:retail-step}
    .retail-step-list li{display:flex;gap:8px;align-items:center;font-weight:650;color:#476078}.retail-step-list li:before{counter-increment:retail-step;content:counter(retail-step);display:grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#eaf4ff;color:#1668c0;font-size:12px}
    .retail-next-step{border:1px solid #bed9f8;border-radius:12px;background:#f1f7ff;padding:17px;margin:18px 0}.retail-next-step h2,.retail-next-step h3{margin-bottom:8px}
    .retail-tools{border:1px solid #dce8f4;border-radius:10px;background:#fff;padding:9px 13px;max-width:100%}.retail-tools>summary{cursor:pointer;font-weight:700;color:#1668c0}.retail-tools[open]>.actions{margin-top:12px}
    .retail-filter-tags{display:flex;gap:7px;flex-wrap:wrap;margin:14px 0}.retail-filter-tags span{padding:5px 10px;border-radius:7px;background:#edf5ff;color:#315a80;font-size:12px}
    .retail-checkout-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(280px,.9fr);gap:20px;align-items:start}.retail-checkout-grid>.card{min-width:0}
    .retail-checkout-grid .ra-cart-row-grid{display:grid;grid-template-columns:110px minmax(0,1fr);gap:12px 16px}.ra-cart-row-grid .field{min-width:0}.ra-cart-product{grid-column:1/-1}.ra-cart-remove{grid-column:1/-1;display:flex;justify-content:flex-end;margin:0}
    .retail-checkout-grid .ra-product{min-width:0}.retail-checkout-grid .ra-cart-item-name{display:block;margin-top:6px;color:#476078;overflow-wrap:anywhere}
    .retail-checkout-grid .ra-recent-sales{min-width:0;table-layout:fixed}.ra-recent-sales th,.ra-recent-sales td{padding:10px 7px;overflow-wrap:anywhere}.ra-recent-sales th:last-child,.ra-recent-sales td:last-child{text-align:right}
    @media(max-width:1150px){.retail-checkout-grid{grid-template-columns:minmax(0,1fr)}}
    @media(max-width:650px){.retail-nav{gap:4px;padding:5px}.retail-nav a{padding:8px 10px;font-size:12px;flex:1 1 auto}.retail-stats{grid-template-columns:minmax(0,1fr)}.retail-checkout-grid .ra-cart-row-grid{grid-template-columns:minmax(0,1fr)}.ra-cart-product,.ra-cart-remove{grid-column:auto}.retail-details{padding:13px}.retail-tools{width:100%}}
    @media print{.retail-nav,.retail-tools{display:none!important}.retail-warning{color:#122c49;background:#fff}}
</style>
<nav class="retail-nav" aria-label="Retail tasks">
    @foreach($retailTasks as [$key, $label, $route])
        <a href="{{ route($route) }}" @if($retailActive === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
