<?php $__env->startSection('title','Test card'); ?>
<?php $__env->startSection('content'); ?>
<div class="form-card">
    <?php echo $__env->make('ra.site._progress', ['step' => 3], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <span class="sample">Test only</span>
    <h1>Test card details</h1>
    <p class="small">This page stands in for the card provider on the test site. Only the test number 4242 4242 4242 4242 is accepted, and nothing is charged.</p>
    <?php echo $__env->make('ra.site._errors', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <form method="POST" action="<?php echo e(route('ra.trial.simulated.submit', ['signup' => $signup->public_id])); ?>" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="ref" value="<?php echo e($ref); ?>">
        <div class="field"><label for="card">Card number</label><input id="card" name="card" inputmode="numeric" placeholder="4242 4242 4242 4242" required></div>
        <div class="row2">
            <div class="field"><label for="expiry">Expiry (MM/YY)</label><input id="expiry" name="expiry" placeholder="12/30" required></div>
            <div class="field"><label for="cvc">CVC</label><input id="cvc" name="cvc" inputmode="numeric" placeholder="123" required></div>
        </div>
        <button class="btn big" type="submit" style="width:100%">Save test card</button>
    </form>
    <p class="small" style="margin-top:14px"><a href="<?php echo e(route('ra.trial.payment', ['signup' => $signup->public_id])); ?>">Back</a></p>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/simulated_card.blade.php ENDPATH**/ ?>