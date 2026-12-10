<?php $__env->startSection('title','Features'); ?>
<?php $__env->startSection('content'); ?>
<section class="hero"><div class="wrap">
    <div class="eyebrow">Features</div>
    <h1>Built for repair counters and phone shops</h1>
    <p class="lead">Repair Access brings repairs, sales, stock, trade-ins and staff together, for one shop or several branches.</p>
</div></section>
<section class="block" style="padding-top:10px"><div class="wrap grid2">
    <div class="card"><h3>Repairs</h3><ul class="ticks"><li>Repair tickets from booking to collection</li><li>Device details, faults and notes on every ticket</li><li>Quotes and customer approval</li><li>Collection checks when the customer picks up</li></ul></div>
    <div class="card"><h3>Sales and till</h3><ul class="ticks"><li>Sell products, accessories and repairs at the counter</li><li>Receipts and refunds</li><li>Gift cards and loyalty points</li><li>Staff sales reports</li></ul></div>
    <div class="card"><h3>Stock</h3><ul class="ticks"><li>Stock levels per branch</li><li>Transfers between branches</li><li>Purchase orders to suppliers</li><li>Import and export stock lists</li></ul></div>
    <div class="card"><h3>Trade-ins and buying</h3><ul class="ticks"><li>Buy devices from customers</li><li>Condition grading and checks</li><li>A record of every device bought and sold</li></ul></div>
    <div class="card"><h3>Shop and staff</h3><ul class="ticks"><li>Several branches under one account</li><li>Roles for owners, managers, cashiers and technicians</li><li>Two-step sign-in for owners and managers</li></ul></div>
    <div class="card"><h3>Online, when you want it</h3><ul class="ticks"><li>Start without a website or domain</li><li>Add a shop website for repair bookings and online orders</li><li>Website orders arrive straight in your POS</li></ul></div>
</div>
<div class="wrap" style="margin-top:26px"><a class="btn" href="<?php echo e(route('ra.trial.form')); ?>">Start free trial</a></div>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/features.blade.php ENDPATH**/ ?>