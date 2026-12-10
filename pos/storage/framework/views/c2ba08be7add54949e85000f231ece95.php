<?php $__env->startSection('title','Welcome'); ?>
<?php $__env->startSection('content'); ?>
<div class="form-card">
    <?php echo $__env->make('ra.site._progress', ['step' => 4], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="eyebrow">Your shop is ready</div>
    <h1>Welcome to Repair Access</h1>
    <p><b><?php echo e($shop->name); ?></b> has been created with a main branch. You are signed in as the owner.</p>
    <dl class="summary">
        <dt>Free month ends</dt><dd><?php echo e(\Carbon\Carbon::parse($plan->trial_ends_on)->format('l j F Y')); ?></dd>
        <dt>First payment</dt><dd><?php echo e('£'.number_format($plan->monthly_pence / 100, 2)); ?> on <?php echo e(\Carbon\Carbon::parse($plan->first_charge_on)->format('l j F Y')); ?></dd>
        <dt>Payment method</dt><dd><?php echo e($plan->payment_method_label); ?><?php if($plan->payment_mode !== 'live'): ?> <span class="sample">Test</span><?php endif; ?></dd>
        <dt>Where to sign in</dt><dd><?php echo e(route('ra.login')); ?></dd>
    </dl>
    <?php if($mfaNeeded): ?>
        <div class="notice" role="note">For security, owners use two-step sign-in. When you open POS you will be asked to scan a code with an authenticator app (such as Google Authenticator or Microsoft Authenticator). It takes about a minute.</div>
    <?php endif; ?>
    <p class="small">You do not need a domain to use POS. You can connect a website later from Website settings.</p>
    <a class="btn big" id="open-pos" href="<?php echo e(route('ra.home')); ?>" style="width:100%">Open my POS</a>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.site.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/site/welcome.blade.php ENDPATH**/ ?>