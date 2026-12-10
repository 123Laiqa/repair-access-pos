<?php $__env->startSection('title', 'Customers'); ?>
<?php $__env->startSection('topbar', 'Customer directory'); ?>
<?php $__env->startSection('content'); ?>
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Customers</h1><p class="sub">Customer details are private to your shop.</p></div></div>
<?php if($canEdit): ?>
<?php ($creatingCustomer = !old('customer_id') && !old('channel')); ?>
<div class="card" id="add-customer"><h2>Add customer</h2>
<form method="POST" action="<?php echo e(route('ra.customers.create')); ?>"><?php echo csrf_field(); ?>
<input type="hidden" name="customer_id" value="">
<input type="hidden" name="customer_request_key" value="<?php echo e($creatingCustomer ? old('customer_request_key', (string) \Illuminate\Support\Str::uuid()) : (string) \Illuminate\Support\Str::uuid()); ?>">
<div class="form-grid"><div class="field"><label>Name *</label><input name="name" required maxlength="160" value="<?php echo e($creatingCustomer ? old('name') : ''); ?>"></div>
<div class="field"><label>Telephone</label><input name="phone" maxlength="40" value="<?php echo e($creatingCustomer ? old('phone') : ''); ?>"></div>
<div class="field"><label>Email</label><input name="email" type="email" value="<?php echo e($creatingCustomer ? old('email') : ''); ?>"></div>
<div class="field"><label for="raNewCustomerAddress">Address (optional)</label><textarea id="raNewCustomerAddress" name="address" maxlength="2000" rows="3"><?php echo e($creatingCustomer ? old('address') : ''); ?></textarea><p class="tiny">Add the customer's address when it is needed for their receipt.</p></div>
<div class="field"><label>Notes</label><textarea name="notes" maxlength="2000"><?php echo e($creatingCustomer ? old('notes') : ''); ?></textarea></div></div><p class="tiny">Matching email or telephone details must be reviewed before creating a separate record. Marketing choices start as unknown.</p><div class="actions"><button class="btn">Save customer</button><button class="btn soft" formaction="<?php echo e(route('ra.customer-records.review')); ?>">Review matching contacts</button></div></form></div>
<?php endif; ?>
<div class="card"><div class="pagehead"><h2>Customer directory</h2><form method="GET"><div class="actions"><input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Name, phone or email" aria-label="Search customers"><button class="btn soft">Search</button></div></form></div>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Telephone</th><th>Email</th><th>Actions</th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $customers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr id="customer-<?php echo e($c->id); ?>"><td><b><?php echo e($c->name); ?></b><div class="table-sub">Customer #<?php echo e($c->id); ?></div><?php if(!empty($c->address)): ?><div class="table-sub" style="white-space:pre-line"><?php echo e($c->address); ?></div><?php endif; ?><div class="table-sub"><?php echo e($c->notes); ?></div></td><td><?php echo e($c->phone ?: '—'); ?></td><td><?php echo e($c->email ?: '—'); ?><?php if($c->has_retail_account ?? false): ?><div class="table-sub">Verified storefront account</div><?php if($canReadStorefront): ?><a href="<?php echo e(request()->fullUrlWithQuery(['storefront_customer'=>$c->id, 'history_page'=>1])); ?>#storefront-history">View storefront requests</a><?php endif; ?>
<?php endif; ?></td><td>
<?php if($canEdit): ?>
<?php ($editingThisCustomer = (int) old('customer_id') === (int) $c->id && !old('channel')); ?>
<a href="<?php echo e(route('ra.customer-records.show', $c->id)); ?>">Review contacts &amp; choices</a>
<details class="details"><summary>Edit</summary><form action="<?php echo e(route('ra.customers.update', $c->id)); ?>" method="POST"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?>
<input type="hidden" name="customer_id" value="<?php echo e($c->id); ?>">
<input type="hidden" name="customer_request_key" value="<?php echo e($editingThisCustomer ? old('customer_request_key', (string) \Illuminate\Support\Str::uuid()) : (string) \Illuminate\Support\Str::uuid()); ?>">
<input type="hidden" name="customer_version" value="<?php echo e($editingThisCustomer ? old('customer_version', app(\App\Services\RaCustomerRecords::class)->customerVersion($c)) : app(\App\Services\RaCustomerRecords::class)->customerVersion($c)); ?>">
<div class="field"><label>Name</label><input name="name" value="<?php echo e($editingThisCustomer ? old('name', $c->name) : $c->name); ?>" required></div>
<div class="field"><label>Phone</label><input name="phone" value="<?php echo e($editingThisCustomer ? old('phone', $c->phone) : $c->phone); ?>"></div>
<div class="field"><label>Email</label><input name="email" type="email" value="<?php echo e($editingThisCustomer ? old('email', $c->email) : $c->email); ?>"></div>
<div class="field"><label for="raCustomerAddress<?php echo e($c->id); ?>">Address (optional)</label><textarea id="raCustomerAddress<?php echo e($c->id); ?>" name="address" maxlength="2000" rows="3"><?php echo e($editingThisCustomer ? old('address', $c->address) : ($c->address ?? '')); ?></textarea></div>
<div class="field"><label>Notes</label><textarea name="notes"><?php echo e($editingThisCustomer ? old('notes', $c->notes) : $c->notes); ?></textarea></div>
<div class="actions"><button class="btn small">Save changes</button><button class="btn small soft" formaction="<?php echo e(route('ra.customer-records.review')); ?>">Review matching contacts</button></div></form></details>
<?php else: ?> <span class="tiny">View only</span> <?php endif; ?></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?> <tr><td colspan="4" class="empty">No customers found.</td></tr><?php endif; ?>
</tbody></table></div><div class="pagination"><?php echo e($customers->links()); ?></div></div>
<?php if($timeline): ?>
<section class="card" id="storefront-history">
<h2>Storefront requests for <?php echo e($timelineCustomer->name); ?></h2>
<div class="table-wrap"><table><thead><tr><th>Date</th><th>Reference</th><th>Request</th><th>Status</th><th>Amount</th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $timeline; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr><td><?php echo e($entry->created_at); ?></td><td><?php echo e($entry->reference); ?></td>
<td><?php echo e(['buy'=>'Collection order','sell'=>'Trade-in','repair'=>'Repair'][$entry->kind] ?? 'Request'); ?></td>
<td><?php echo e(ucfirst(str_replace('_', ' ', $entry->repair_status ?? $entry->status))); ?></td>
<td>£<?php echo e(number_format($entry->total_pence / 100, 2)); ?></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?> <tr><td colspan="5">No linked storefront requests are visible to you.</td></tr><?php endif; ?>
</tbody></table></div>
<?php echo e($timeline->fragment('storefront-history')->links()); ?>

</section>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('ra.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/operations/customers.blade.php ENDPATH**/ ?>