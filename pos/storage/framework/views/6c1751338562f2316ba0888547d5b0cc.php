<?php $__env->startSection('title','Add a payment method'); ?>
<?php $__env->startSection('content'); ?>
<div class="form-card">
    <?php echo $__env->make('ra.site._progress', ['step' => 3], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="eyebrow">Email confirmed</div>
    <h1>Add a payment method</h1>
    <p>Nothing is taken today. We save your card so your plan can carry on after the free month.</p>
    <?php echo $__env->make('ra.site._errors', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <dl class="summary">
        <dt>Shop</dt><dd><?php echo e($signup->shop_name); ?></dd>
        <dt>Plan</dt><dd>Repair Access POS, <?php echo e($price); ?> a month</dd>
        <dt>Free month</dt><dd>Today until <?php echo e($firstCharge->copy()->subDay()->format('l j F Y')); ?></dd>
        <dt>First payment</dt><dd id="first-charge"><?php echo e($price); ?> on <?php echo e($firstCharge->format('l j F Y')); ?>, then on the same day each month</dd>
    </dl>
    <?php if($testMode): ?>
        <div class="notice test" role="note"><b>Test site:</b> <?php echo e($gateway === 'stripe_test' ? 'Stripe is in test mode. Use the test card 4242 4242 4242 4242, any future date and any CVC.' : 'a built-in test card page is used. No card details leave this server.'); ?></div>
    <?php endif; ?>
    <form method="POST" action="<?php echo e(route('ra.trial.payment.start', ['signup' => $signup->public_id])); ?>">
        <?php echo csrf_field(); ?>
        <label class="check"><input type="checkbox" name="charge_terms" value="1"><span>I understand <?php echo e($price); ?> will be taken on <?php echo e($firstCharge->format('j F Y')); ?> and every month after, unless I cancel before then.</span></label>
        <button class="btn big" type="submit" style="width:100%">Add payment method</button>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/payment.blade.php ENDPATH**/ ?>