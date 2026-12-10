<?php $__env->startSection('title','See a demo'); ?>
<?php $__env->startSection('content'); ?>
<section class="hero"><div class="wrap">
    <div class="eyebrow">Demo</div>
    <h1>A look inside Repair Access</h1>
    <p class="lead">These screens use made-up sample data. Nothing here can be changed. To try it properly, start a free trial and you get your own private shop.</p>
</div></section>
<section class="block" style="padding-top:10px"><div class="wrap">
    <div class="card" style="margin-bottom:18px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap"><h3>Today at Sample Phone Repairs</h3><span class="sample">Sample data</span></div>
        <div class="grid3" style="margin-top:14px">
            <div class="card"><p>Sales today</p><div class="price" style="font-size:30px">£1,284</div></div>
            <div class="card"><p>Open repairs</p><div class="price" style="font-size:30px">17</div></div>
            <div class="card"><p>Ready to collect</p><div class="price" style="font-size:30px">5</div></div>
        </div>
    </div>
    <div class="card" style="margin-bottom:18px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap"><h3>Repair tickets</h3><span class="sample">Sample data</span></div>
        <div style="overflow-x:auto"><table class="demo">
            <thead><tr><th>Ticket</th><th>Device</th><th>Fault</th><th>Status</th><th>Due</th></tr></thead>
            <tbody>
                <tr><td>R-1042</td><td>iPhone 13</td><td>Cracked screen</td><td>In repair</td><td>Today 4pm</td></tr>
                <tr><td>R-1041</td><td>Galaxy S22</td><td>Battery</td><td>Ready to collect</td><td>Today</td></tr>
                <tr><td>R-1039</td><td>iPad 9th gen</td><td>Charging port</td><td>Waiting for part</td><td>Fri</td></tr>
                <tr><td>R-1036</td><td>Pixel 7</td><td>Rear camera</td><td>Quote sent</td><td>Mon</td></tr>
            </tbody>
        </table></div>
    </div>
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap"><h3>Stock across branches</h3><span class="sample">Sample data</span></div>
        <div style="overflow-x:auto"><table class="demo">
            <thead><tr><th>Item</th><th>Town centre</th><th>Retail park</th><th>Reorder at</th></tr></thead>
            <tbody>
                <tr><td>iPhone 13 screen</td><td>6</td><td>2</td><td>3</td></tr>
                <tr><td>USB-C cable 1m</td><td>40</td><td>25</td><td>15</td></tr>
                <tr><td>Galaxy S22 battery</td><td>1</td><td>4</td><td>2</td></tr>
            </tbody>
        </table></div>
    </div>
    <div class="cta-row" style="margin-top:24px"><a class="btn" href="<?php echo e(route('ra.trial.form')); ?>">Start your own free trial</a></div>
</div></section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/demo.blade.php ENDPATH**/ ?>