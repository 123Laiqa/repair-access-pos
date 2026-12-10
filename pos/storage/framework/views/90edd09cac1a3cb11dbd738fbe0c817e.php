<?php $__env->startSection('title','Branches'); ?>
<?php $__env->startSection('topbar','Branches & locations'); ?>
<?php $__env->startSection('content'); ?>
    <div class="pagehead"><div><div class="eyebrow">Shop management</div><h1>Branches</h1><p class="sub">Manage store profiles, opening information and branch availability.</p></div><?php if($owner): ?><a class="btn" href="#create-branch">＋ Add branch</a><?php endif; ?></div>
    <div class="card"><h2>Your locations <span class="pill"><?php echo e(count($branches)); ?> records</span></h2>
        <div class="table-wrap"><table><thead><tr><th>Location</th><th>Contact</th><th>Availability</th><th>Actions</th></tr></thead><tbody>
        <?php $__empty_1 = true; $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $b): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <tr><td><div class="table-title"><?php echo e($b->name); ?></div><div class="table-sub"><?php echo e(implode(', ', array_filter([$b->address,$b->city,$b->postcode])) ?: 'No address yet'); ?></div><div class="tiny">Branch #<?php echo e($b->id); ?></div></td>
                <td><?php echo e($b->phone ?: '—'); ?><div class="table-sub"><?php echo e($b->email ?: ''); ?></div></td>
                <td><span class="pill <?php echo e($b->trashed() ? 'archived' : ($b->is_active ? 'active' : 'disabled')); ?>"><?php echo e($b->trashed() ? 'Archived' : ($b->is_active ? 'Active' : 'Inactive')); ?></span></td>
                <td style="min-width:250px">
                    <?php if($owner): ?>
                        <?php if($b->trashed()): ?>
                            <form method="POST" action="<?php echo e(route('ra.branches.restore',$b->id)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?><button type="submit" class="btn soft small">Restore branch</button></form>
                            
                            <details class="details" style="margin-top:10px"><summary style="color:#a42332">Permanently delete unused branch</summary>
                                <p class="tiny">Irreversible. Only an archived branch with no linked orders, repairs, sales, stock or other business records can be deleted. Existing business history is never wiped.</p>
                                <form method="POST" action="<?php echo e(route('ra.branches.permanent',$b->id)); ?>" onsubmit="return confirm('Permanently delete this UNUSED branch profile? This cannot be undone. Historical business data is preserved.');">
                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                    <label class="tiny" for="w50-delete-<?php echo e($b->id); ?>">Type DELETE BRANCH <?php echo e($b->id); ?> to confirm</label>
                                    <input id="w50-delete-<?php echo e($b->id); ?>" name="confirmation" required autocomplete="off" placeholder="DELETE BRANCH <?php echo e($b->id); ?>" pattern="DELETE BRANCH <?php echo e($b->id); ?>" title="Enter DELETE BRANCH <?php echo e($b->id); ?> exactly">
                                    <button class="btn danger small" type="submit" style="margin-top:8px">Permanently Delete</button>
                                </form>
                            </details>
                        <?php else: ?>
                            <details class="details"><summary>Edit details</summary>
                                <form action="<?php echo e(route('ra.branches.update',$b->id)); ?>" method="POST"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?>
                                    <div class="field"><label>Branch name</label><input name="name" value="<?php echo e($b->name); ?>" required></div>
                                    <div class="field"><label>Address</label><input name="address" value="<?php echo e($b->address); ?>"></div>
                                    <div class="field"><label>City</label><input name="city" value="<?php echo e($b->city); ?>"></div>
                                    <div class="field"><label>Postcode</label><input name="postcode" value="<?php echo e($b->postcode); ?>"></div>
                                    <div class="field"><label>Phone</label><input name="phone" value="<?php echo e($b->phone); ?>"></div>
                                    <div class="field"><label>Email</label><input name="email" type="email" value="<?php echo e($b->email); ?>"></div>
                                    <div class="field"><label>Opening hours</label><textarea name="opening_hours" placeholder="Mon-Fri: 9am-6pm"><?php echo e($b->opening_hours); ?></textarea></div>
                                    <button type="submit" class="btn small">Save branch</button>
                                </form>
                            </details>
                            <div class="actions">
                                <form method="POST" action="<?php echo e(route('ra.branches.toggle',$b->id)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?><button type="submit" class="btn soft small"><?php echo e($b->is_active ? 'Deactivate' : 'Activate'); ?></button></form>
                                <form method="POST" action="<?php echo e(route('ra.branches.archive',$b->id)); ?>" onsubmit="return confirm('Archive this branch? Historical records will be retained and the branch will become inactive.')"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?><button type="submit" class="btn danger small">Archive</button></form>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="tiny">Read-only access</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <tr><td colspan="4"><div class="empty"><span class="empty-icon">⌂</span><b>No branches here yet</b><p><?php if($owner): ?>Add your first shop location to get started.<?php else: ?> Ask the owner to assign you a branch.<?php endif; ?></p></div></td></tr>
        <?php endif; ?>
        </tbody></table></div>
    </div>
    <?php if($owner): ?>
    <div class="card" id="create-branch" style="max-width:920px"><div class="eyebrow">New location</div><h2>Add branch</h2>
        <form action="<?php echo e(route('ra.branches.create')); ?>" method="POST"><?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field"><label for="newbranch">Branch name</label><input id="newbranch" name="name" value="<?php echo e(old('name')); ?>" required></div>
                <div class="field"><label>Address</label><input name="address" value="<?php echo e(old('address')); ?>"></div>
                <div class="field"><label>City</label><input name="city" value="<?php echo e(old('city')); ?>"></div>
                <div class="field"><label>Postcode</label><input name="postcode" value="<?php echo e(old('postcode')); ?>"></div>
                <div class="field"><label>Phone</label><input name="phone" value="<?php echo e(old('phone')); ?>"></div>
                <div class="field"><label>Email</label><input type="email" name="email" value="<?php echo e(old('email')); ?>"></div>
                <div class="field full"><label>Opening hours (optional)</label><textarea name="opening_hours" placeholder="Mon–Sat: 9:00–18:00"><?php echo e(old('opening_hours')); ?></textarea></div>
            </div>
            <button type="submit" class="btn">Create branch →</button>
        </form>
    </div>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/branches.blade.php ENDPATH**/ ?>