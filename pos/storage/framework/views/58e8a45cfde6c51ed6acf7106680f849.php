<?php $__env->startSection('title','POS Overview'); ?>
<?php $__env->startSection('topbar','Shop overview'); ?>
<?php $__env->startSection('content'); ?>

<style>
/* POS-08 approved first screen (7 Dec 2026): three equal counter actions with room above and below. */
.ra-first{padding:24px 0 40px;min-height:calc(100vh - 230px);display:flex;flex-direction:column;justify-content:center}
.ra-first h1{margin:0 0 18px}
.ra-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.ra-action{display:flex;gap:16px;align-items:center;min-height:132px;padding:22px;border:1px solid var(--edge);border-radius:18px;background:linear-gradient(145deg,#fff 12%,var(--tint));box-shadow:0 3px 9px #182f4810;color:#172e43;text-decoration:none}
.ra-action:hover,.ra-action:focus-visible{border-color:var(--ink);box-shadow:0 6px 18px #182f4824}.ra-action:focus-visible{outline:2px solid var(--ink);outline-offset:3px}
.ra-action .ico{flex:none;display:grid;place-items:center;width:54px;height:54px;border-radius:15px;background:var(--tint);color:var(--ink);font-size:30px;font-weight:700;line-height:1}
.ra-action strong{display:block;font-size:22px;line-height:1.2}.ra-action small{display:block;font-size:14px;color:#4c5e6b;margin-top:5px}
.ra-action.off{opacity:.55;pointer-events:none}.ra-action.off small{color:#8a2b2b}
.ra-first .more{margin-top:26px;font-weight:700}
@media(max-width:900px){.ra-actions{grid-template-columns:1fr;gap:10px}.ra-action{min-height:0;padding:14px 16px}.ra-action .ico{width:42px;height:42px;font-size:24px}.ra-action strong{font-size:18px}.ra-first{min-height:0;padding:16px 0 28px}}
</style>
<?php
    $raRetail = \App\Support\RaShopFeatures::states((int) auth()->user()->ra_shop_id);
    $raRole = auth()->user()->ra_role;
    $raBranch = \App\Support\RaActiveBranch::id(auth()->user());
    $raCounter = in_array($raRole, ['owner','manager','cashier'], true);
    $raCards = [
        ['title' => 'Stock In', 'text' => 'Add a device or accessory to stock.', 'ico' => '+', 'ink' => '#96500c', 'tint' => '#fff2dd', 'edge' => '#ead9be',
         'ok' => in_array($raRole, ['owner','manager'], true) && $raRetail['retail-buyback']['enabled'], 'why' => $raRetail['retail-buyback']['enabled'] ? 'Owner or manager access needed' : 'Buy-from-customer is switched off',
         'url' => route('ra.catalog.index', ['tab' => 'intakes', 'branch' => $raBranch])],
        ['title' => 'Stock Out', 'text' => 'Find an item and start a sale.', 'ico' => '−', 'ink' => '#146b51', 'tint' => '#e6f6ee', 'edge' => '#c5e0d4',
         'ok' => $raCounter && $raRetail['retail-checkout']['enabled'], 'why' => $raRetail['retail-checkout']['enabled'] ? 'Counter access needed' : 'Checkout is switched off',
         'url' => route('ra.checkout', ['branch' => $raBranch])],
        ['title' => 'Book Repair', 'text' => 'Start a repair for a walk-in customer.', 'ico' => '⚒', 'ink' => '#12568d', 'tint' => '#eaf4ff', 'edge' => '#c7dced',
         'ok' => $raCounter && $raRetail['retail-repairs']['enabled'], 'why' => $raRetail['retail-repairs']['enabled'] ? 'Counter access needed' : 'Repairs are switched off',
         'url' => route('ra.fast_repair', ['branch' => $raBranch])],
    ];
?>
<section class="ra-first" aria-labelledby="ra-first-title">
    <h1 id="ra-first-title">Overview</h1>
    <div class="ra-actions" role="group" aria-label="Counter actions">
    <?php $__currentLoopData = $raCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <a class="ra-action <?php echo e($c['ok'] ? '' : 'off'); ?>" href="<?php echo e($c['ok'] ? $c['url'] : '#'); ?>" <?php if (! ($c['ok'])): ?> aria-disabled="true" tabindex="-1" <?php endif; ?> style="--ink:<?php echo e($c['ink']); ?>;--tint:<?php echo e($c['tint']); ?>;--edge:<?php echo e($c['edge']); ?>">
            <span class="ico" aria-hidden="true"><?php echo e($c['ico']); ?></span>
            <span><strong><?php echo e($c['title']); ?></strong><small><?php echo e($c['ok'] ? $c['text'] : $c['why']); ?></small></span>
        </a>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
    <a href="#ra-today" class="more">View today’s bookings and sales ↓</a>
</section>
<div id="ra-today"></div>
<?php if(isset($today)): ?><?php echo $__env->make('ra.partials.today_bookings_sales', ['today' => $today], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php endif; ?>
    <div class="pagehead"><div><div class="eyebrow">Shop Workspace</div><h1>Welcome to <?php echo e($shop->name); ?></h1><p class="sub">Your daily operations, team and branch management in one place.</p></div><span class="pill approved">Account approved</span></div>
    <div class="grid">
        <div class="stat"><span class="stat-icon">⌂</span><div class="label">Active branches</div><strong><?php echo e($branchCount); ?></strong><span class="hint">Connected to your shop</span></div>
        <div class="stat"><span class="stat-icon">♧</span><div class="label">Active accounts</div><strong><?php echo e($staffCount); ?></strong><span class="hint">Including the shop owner</span></div>
        <div class="stat"><span class="stat-icon">✓</span><div class="label">Shop status</div><strong style="font-size:21px;margin-top:13px">Approved</strong><span class="hint">Your account is active</span></div>
        <div class="stat"><span class="stat-icon">◫</span><div class="label">Subscription</div><strong style="font-size:21px;margin-top:13px">Basic · Free</strong><span class="hint">Current POS foundation</span></div>
    </div>
    <div class="grid" style="margin-top:18px">
        <?php if($dailySalesPence !== null): ?>
            <div class="stat"><span class="stat-icon">£</span><div class="label">Sales today</div><strong>£<?php echo e(number_format($dailySalesPence/100,2)); ?></strong><span class="hint">Completed sales before refunds</span></div>
        <?php endif; ?>
        <div class="stat"><span class="stat-icon">◇</span><div class="label">Open repairs</div><strong><?php echo e($openRepairs); ?></strong><span class="hint">Within your assigned branches</span></div>
        <div class="stat"><span class="stat-icon">♙</span><div class="label">Customers</div><strong><?php echo e($customerCount); ?></strong><span class="hint">Shop-wide customer records</span></div>
    </div>
    <div class="card" style="margin-top:22px"><h2>Daily shop actions</h2><div class="quick">
    <?php if(in_array(auth()->user()->ra_role, ['owner','manager','cashier']) && $raRetail['retail-checkout']['enabled']): ?>
        <a class="btn" href="<?php echo e(route('ra.checkout')); ?>">Open checkout →</a>
    <?php endif; ?>
    <?php if(in_array(auth()->user()->ra_role,['owner','manager','cashier']) && $raRetail['retail-repairs']['enabled']): ?>
    <a class="btn" href="<?php echo e(route('ra.fast_repair')); ?>">＋ New Repair Booking →</a>
    <?php endif; ?>
    <?php if($raRetail['retail-repairs']['enabled']): ?><a class="btn soft" href="<?php echo e(route('ra.repairs')); ?>">Repair tickets →</a><?php endif; ?>
    <?php if($raRetail['retail-customers']['enabled']): ?><a class="btn soft" href="<?php echo e(route('ra.customers')); ?>">Customers →</a><?php endif; ?>
    <?php if($raRetail['retail-catalogue']['enabled']): ?><a class="btn soft" href="<?php echo e(route('ra.products')); ?>">Products →</a><?php endif; ?>
    <?php if(in_array(auth()->user()->ra_role, ['owner','manager'])): ?>
        <?php if($raRetail['retail-stock']['enabled']): ?><a class="btn soft" href="<?php echo e(route('ra.inventory')); ?>">Inventory →</a><?php endif; ?>
        <?php if($raRetail['retail-support']['enabled']): ?><a class="btn soft" href="<?php echo e(route('ra.support')); ?>">Support →</a><?php endif; ?>
    <?php endif; ?>
</div><p class="tiny">Checkout records cash or card and bank payments already received through an external provider.</p></div>
<div class="feature" style="margin-top:22px"><b>Build your shop workspace</b><p class="sub">Add locations, create staff access and set up your team before importing products and repairs.</p><div class="quick"><a href="<?php echo e(route('ra.branches')); ?>" class="btn">Manage branches →</a><?php if(auth()->user()->ra_role === 'owner'): ?><a href="<?php echo e(route('ra.staff')); ?>" class="btn soft">Manage staff →</a><?php endif; ?></div></div>
    <div class="grid two"><div class="card"><h2>Retail tools</h2><p>Customers, products and branch inventory</p><p>Recorded sales, receipts, returns and linked replacement sales</p><p>Cash movements, till reconciliation and reports</p></div>
    <?php if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true)): ?>
    <div class="card"><h2>Online card payments</h2><p class="muted">Review payment attempts and check whether new online payments are available.</p><a class="btn soft" href="<?php echo e(route('ra.stripe.payments.index')); ?>">Online payments</a><?php if(auth()->user()->ra_role==='owner'): ?><p><a href="<?php echo e(route('ra.stripe.settings')); ?>">Payment settings</a></p><?php endif; ?></div>
    <?php endif; ?></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/pos.blade.php ENDPATH**/ ?>