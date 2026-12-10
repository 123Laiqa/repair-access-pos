<?php if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true)): ?>
<?php $rFlags = \App\Support\RaShopFeatures::states((int)auth()->user()->ra_shop_id); ?>
<?php if (! ($sidebar ?? false)): ?>
<nav class="counter-actions" aria-label="Shop counter actions">
<?php endif; ?>
    <?php if($rFlags['retail-repairs']['enabled']): ?><a class="<?php echo e(($sidebar ?? false) ? 'nav-link counter-action' : ''); ?>" href="<?php echo e(route('ra.fast_repair')); ?>">Book Repair</a><?php endif; ?>
    <?php if($rFlags['retail-checkout']['enabled']): ?><a class="<?php echo e(($sidebar ?? false) ? 'nav-link counter-action' : ''); ?>" href="<?php echo e(route('ra.checkout')); ?>">Checkout</a><?php endif; ?>
    <?php if($rFlags['retail-checkout']['enabled'] && $rFlags['retail-accessories']['enabled']): ?><a class="<?php echo e(($sidebar ?? false) ? 'nav-link counter-action' : ''); ?>" href="<?php echo e(route('ra.checkout',['channel'=>'accessories'])); ?>">Buy Accessories</a><?php endif; ?>
    <?php if(in_array(auth()->user()->ra_role,['owner','manager'],true) && $rFlags['retail-buyback']['enabled']): ?>
    <a class="<?php echo e(($sidebar ?? false) ? 'nav-link counter-action' : ''); ?>" href="<?php echo e(route('ra.catalog.index',['tab'=>'intakes'])); ?>">Sell to Us – Device Trade-in</a>
    <?php endif; ?>
<?php if (! ($sidebar ?? false)): ?>
</nav>
<?php endif; ?>
<?php endif; ?>
<?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/counter-shortcuts.blade.php ENDPATH**/ ?>