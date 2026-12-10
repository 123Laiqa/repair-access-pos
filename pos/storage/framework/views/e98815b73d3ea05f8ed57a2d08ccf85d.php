<?php ($raRenewal = auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner', 'manager'], true) && \App\Services\RaWebsiteRenewal::installed() ? app(\App\Services\RaWebsiteRenewal::class)->row((int) auth()->user()->ra_shop_id) : null); ?>
<?php if($raRenewal && in_array($raRenewal->status, ['past_due', 'suspended'], true)): ?>
<div class="notice error ra-renewal" role="alert">
    <?php if($raRenewal->status === 'past_due'): ?>
        <b>Your website renewal payment did not go through.</b>
        Please update your payment by <?php echo e(\Illuminate\Support\Carbon::parse($raRenewal->grace_ends_at, 'UTC')->setTimezone('Europe/London')->format('l j F')); ?> to keep your website online.
    <?php else: ?>
        <b>Your website is showing "Temporarily unavailable" to visitors</b> because the renewal payment was not received.
    <?php endif; ?>
    Your POS keeps working as normal.
    <?php if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.billing')): ?><a href="<?php echo e(route('ra.billing')); ?>">Billing</a><?php endif; ?>
</div>
<?php endif; ?>
<?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/website-renewal/_banner.blade.php ENDPATH**/ ?>