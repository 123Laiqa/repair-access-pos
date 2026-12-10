<?php if(Route::has('ra.features.shop') && Route::has('ra.features.admin') && in_array(auth()->user()->ra_role, ['owner', 'super_admin'], true)): ?>
    <div class="nav-label">Workspace</div>
    <a href="<?php echo e(route(auth()->user()->ra_role === 'super_admin' ? 'ra.features.admin' : 'ra.features.shop')); ?>"
       class="nav-link <?php echo e(request()->routeIs('ra.features.*') ? 'active' : ''); ?>"><span aria-hidden="true" class="nav-icon">⚙</span> Manage Features</a>
<?php endif; ?>
<?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/features/nav.blade.php ENDPATH**/ ?>