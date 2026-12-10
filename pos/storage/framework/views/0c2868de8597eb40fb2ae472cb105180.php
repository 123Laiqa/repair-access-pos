<?php $__env->startSection('title','Check your email'); ?>
<?php $__env->startSection('content'); ?>
<div class="form-card">
    <?php echo $__env->make('ra.site._progress', ['step' => 2], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <h1>Check your email</h1>
    <?php if($signup): ?>
        <p>We sent a link to <b><?php echo e($signup->email); ?></b>. Open it to confirm your email and carry on setting up <b><?php echo e($signup->shop_name); ?></b>.</p>
    <?php else: ?>
        <p>We sent you a link. Open it to confirm your email and carry on.</p>
    <?php endif; ?>
    <p class="small">The link works for <?php echo e(config('ra_trial.token_ttl_hours')); ?> hours. You can close this page and come back to the link later. Your details are saved.</p>
    <?php if($testLink): ?>
        <div class="notice test" role="note"><b>Test site:</b> emails are not sent here. Use this link instead:<br><a id="test-verify-link" href="<?php echo e($testLink); ?>">Confirm my email</a></div>
    <?php endif; ?>
    <p class="small">Wrong email, or no email arrived? <a href="<?php echo e(route('ra.trial.form')); ?>">Start again</a> with the same details. We will send a new link.</p>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/sent.blade.php ENDPATH**/ ?>