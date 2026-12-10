<?php $__env->startSection('title','Pricing'); ?>
<?php $__env->startSection('content'); ?>
<section class="hero"><div class="wrap">
    <div class="eyebrow">Pricing</div>
    <h1>One simple plan</h1>
    <p class="lead">Try everything free for a month. After that, one monthly price per shop.</p>
</div></section>
<section class="block" style="padding-top:10px"><div class="wrap grid2">
    <div class="card">
        <h3>Repair Access POS</h3>
        <div class="price"><?php echo e($price); ?> <small>a month</small></div>
        <p>First month free. If you start today, your first payment would be on <b><?php echo e($firstCharge->format('j F Y')); ?></b>.</p>
        <ul class="ticks"><li>Repairs, till, stock, trade-ins and customers</li><li>All your branches and staff</li><li>Use it in your browser on our address, no domain needed</li><li>Cancel before your first payment and pay nothing</li></ul>
        <a class="btn" href="<?php echo e(route('ra.trial.form')); ?>">Start free trial</a>
    </div>
    <div class="card">
        <h3>Shop website (optional)</h3>
        <div class="price">£850 <small>one-off</small></div>
        <p>A website for your shop, connected to your POS. The price includes hosting and maintenance for the first year.</p>
        <ul class="ticks"><li>Repair bookings and online orders go straight to POS</li><li>Set up when you are ready, not part of the trial</li></ul>
        <p class="small">Prices after the first year will be confirmed before you buy.</p>
    </div>
</div></section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/pricing.blade.php ENDPATH**/ ?>