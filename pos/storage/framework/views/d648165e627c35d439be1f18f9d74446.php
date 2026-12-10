<section class="card" style="margin-top:8px" aria-labelledby="ra-today-title">
<h2 id="ra-today-title">Today’s bookings &amp; sales <span class="tiny"><?php echo e(\Illuminate\Support\Carbon::parse($today['date'])->format('l d M')); ?> · your branches</span></h2>
<div class="grid" style="margin:10px 0">
<div class="stat"><div class="label">Repair bookings</div><strong><?php echo e($today['bookings']->count()); ?></strong><span class="hint">Not counted as takings</span></div>
<div class="stat"><div class="label">Completed sales</div><strong><?php echo e($today['sales_count']); ?></strong><span class="hint">All sources</span></div>
<div class="stat"><div class="label">Sales total</div><strong>£<?php echo e(number_format($today['total_pence'] / 100, 2)); ?></strong><span class="hint">Before refunds</span></div>
</div>
<nav class="quick" aria-label="Filter sales by source" style="margin-bottom:10px">
<?php $__currentLoopData = \App\Services\RaTodayActivity::SOURCES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $k => $l): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<a class="btn <?php echo e($today['source'] === $k ? '' : 'soft'); ?> small" href="<?php echo e(request()->fullUrlWithQuery(['source' => $k])); ?>#ra-today" <?php if($today['source'] === $k): ?> aria-current="true" <?php endif; ?>><?php echo e($l); ?> (<?php echo e($today['counts'][$k]); ?>)</a>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</nav>
<?php if(in_array($today['source'], ['website','app','backmarket','ebay','amazon'], true) && ($today['status'][$today['source']] ?? '') !== 'connected'): ?>
<p class="notice"><?php echo e(\App\Services\RaTodayActivity::SOURCES[$today['source']]); ?> is not connected, so no orders are imported from it.</p>
<?php endif; ?>
<div class="table-wrap"><table><thead><tr><th>Source</th><th>Reference</th><th>Branch</th><th>Time</th><th>Status</th><th style="text-align:right">Amount</th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $today['rows']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><?php echo e(\App\Services\RaTodayActivity::SOURCES[$row['source']]); ?></td><td><?php if($row['url']): ?><a href="<?php echo e($row['url']); ?>"><?php echo e($row['reference']); ?></a><?php else: ?><?php echo e($row['reference']); ?><?php endif; ?></td><td><?php echo e($row['branch']); ?></td><td><?php echo e($row['time']); ?></td><td><?php echo e($row['status']); ?></td><td style="text-align:right"><?php echo e($row['amount_pence'] < 0 ? '−' : ''); ?>£<?php echo e(number_format(abs($row['amount_pence']) / 100, 2)); ?></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6" class="empty">No sales <?php echo e($today['source'] === 'all' ? '' : 'from this source '); ?>today.</td></tr><?php endif; ?>
</tbody></table></div>
<h3 style="margin-top:18px">Today’s appointments and bookings</h3>
<div class="table-wrap"><table><thead><tr><th>Time</th><th>Source</th><th>Reference</th><th>Device</th><th>Branch</th><th>Status</th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $today['bookings']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $b): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><?php echo e($b['time']); ?></td><td><?php echo e($b['source']); ?></td><td><?php echo e($b['reference']); ?><?php echo e($b['customer'] ? ' · ' . $b['customer'] : ''); ?></td><td><?php echo e($b['device']); ?></td><td><?php echo e($b['branch']); ?></td><td><?php echo e($b['status']); ?></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6" class="empty">No bookings today.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="tiny">A repair booking becomes takings only when its sale is recorded. Times are UK time.</p>
</section>
<?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/partials/today_bookings_sales.blade.php ENDPATH**/ ?>