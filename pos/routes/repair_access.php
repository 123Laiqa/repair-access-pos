<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RaController as Ra;

Route::get('/', [Ra::class, 'home'])->name('ra.home');
Route::middleware('guest')->group(function () {
    Route::get('/login', [Ra::class, 'loginForm'])->name('ra.login');
    Route::get('/auth/login', [Ra::class, 'loginForm'])->name('login');
    Route::post('/login', [Ra::class, 'login'])->middleware('throttle:30,1')->name('ra.login.submit');
    Route::get('/register', [Ra::class, 'registerForm'])->name('ra.register');
    Route::post('/register', [Ra::class, 'register'])->middleware('throttle:5,60')->name('ra.register.submit');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [Ra::class, 'logout'])->name('ra.logout');
    Route::get('/pending', [Ra::class, 'pending'])->name('ra.pending');
    Route::get('/admin', [Ra::class, 'adminDashboard'])->name('ra.admin');
    Route::post('/admin/shops', [Ra::class, 'createShop'])->name('ra.admin.shops.create');
    Route::patch('/admin/shops/{shop}/profile', [Ra::class, 'updateShop'])->name('ra.admin.shops.update');
    Route::patch('/admin/shops/{shop}', [Ra::class, 'review'])->name('ra.review');
    Route::get('/pos', [Ra::class, 'pos'])->name('ra.pos');
    Route::post('/pos/first-setup', \App\Http\Controllers\RaFirstSetupController::class)->middleware('throttle:30,1')->name('ra.first-setup');
    Route::get('/pos/branches', [Ra::class, 'branches'])->name('ra.branches');
    Route::post('/pos/branches', [Ra::class, 'saveBranch'])->name('ra.branches.create');
    Route::patch('/pos/branches/{branchId}', [Ra::class, 'updateBranch'])->name('ra.branches.update');
    Route::patch('/pos/branches/{branchId}/toggle', [Ra::class, 'toggleBranch'])->name('ra.branches.toggle');
    Route::delete('/pos/branches/{branchId}', [Ra::class, 'archiveBranch'])->name('ra.branches.archive');
    Route::patch('/pos/branches/{branchId}/restore', [Ra::class, 'restoreBranch'])->name('ra.branches.restore');
    Route::get('/pos/staff', [Ra::class, 'staff'])->name('ra.staff');
    Route::post('/pos/staff', [Ra::class, 'saveStaff'])->name('ra.staff.create');
    Route::patch('/pos/staff/{userId}', [Ra::class, 'updateStaff'])->name('ra.staff.update');
    Route::patch('/pos/staff/{userId}/toggle', [Ra::class, 'toggleStaff'])->name('ra.staff.toggle');
    Route::delete('/pos/staff/{userId}', [Ra::class, 'archiveStaff'])->name('ra.staff.archive');
    Route::delete('/pos/staff/{userId}/permanent', [\App\Http\Controllers\RaController::class, 'permanentlyDeleteStaff'])->whereNumber('userId')->name('ra.staff.permanent');
    Route::patch('/pos/staff/{userId}/restore', [Ra::class, 'restoreStaff'])->name('ra.staff.restore');
});

// Release 1.2 - live store operations, each action checks shop and branch access.
Route::middleware('auth')->group(function () {
    Route::get('/pos/customers', [\App\Http\Controllers\RaOperationsController::class, 'customers'])->name('ra.customers');
    Route::post('/pos/customers', [\App\Http\Controllers\RaOperationsController::class, 'createCustomer'])->name('ra.customers.create');
    Route::patch('/pos/customers/{id}', [\App\Http\Controllers\RaOperationsController::class, 'updateCustomer'])->name('ra.customers.update');
    Route::get('/pos/products', [\App\Http\Controllers\RaOperationsController::class, 'products'])->name('ra.products');
    Route::get('/pos/products/bulk', [\App\Http\Controllers\RaProductsBulkController::class, 'index'])->name('ra.products.bulk');
    Route::post('/pos/products/bulk/review/{review}', [\App\Http\Controllers\RaProductReviewController::class, 'commit'])->middleware('throttle:60,1')->name('ra.products.review.commit');
    Route::get('/pos/products/bulk/review/{review}', [\App\Http\Controllers\RaProductReviewController::class, 'reviewReceipt'])->middleware('throttle:60,1')->name('ra.products.review.receipt');
    Route::post('/pos/products/bulk/review', [\App\Http\Controllers\RaProductReviewController::class, 'preview'])->middleware('throttle:60,1')->name('ra.products.review.preview');
    Route::post('/pos/products/bulk', [\App\Http\Controllers\RaProductsBulkController::class, 'save'])->middleware('throttle:60,1')->name('ra.products.bulk.save');
    Route::get('/pos/inventory/grid', [\App\Http\Controllers\RaProductsBulkController::class, 'inventory'])->name('ra.inventory.grid');
    Route::post('/pos/inventory/grid', [\App\Http\Controllers\RaProductsBulkController::class, 'inventorySave'])->middleware('throttle:60,1')->name('ra.inventory.grid.save');
    Route::post('/pos/products', [\App\Http\Controllers\RaOperationsController::class, 'createProduct'])->name('ra.products.create');
    Route::patch('/pos/products/{id}', [\App\Http\Controllers\RaOperationsController::class, 'updateProduct'])->name('ra.products.update');
    Route::get('/pos/inventory', [\App\Http\Controllers\RaOperationsController::class, 'inventory'])->name('ra.inventory');
    require __DIR__.'/ra_stock_files.php';
    Route::get('/pos/catalog/buy-intakes/offers/{product}', [\App\Http\Controllers\RaCatalogueController::class, 'intakeOffers'])->whereNumber('product')->name('ra.catalog.intake.offers');
    Route::post('/pos/inventory/adjust', [\App\Http\Controllers\RaOperationsController::class, 'adjustStock'])->name('ra.inventory.adjust');
    Route::get('/pos/checkout', [\App\Http\Controllers\RaOperationsController::class, 'checkout'])->name('ra.checkout');
    Route::post('/pos/checkout', [\App\Http\Controllers\RaOperationsController::class, 'completeSale'])->name('ra.checkout.complete');
    Route::get('/pos/checkout/customers', [\App\Http\Controllers\RaCheckoutCustomersController::class, 'index'])->middleware('throttle:240,1,ra-till-customer-find')->name('ra.checkout.customers');
    Route::post('/pos/checkout/customers', [\App\Http\Controllers\RaCheckoutCustomersController::class, 'store'])->middleware('throttle:60,1,ra-till-customer-add')->name('ra.checkout.customers.create');
    Route::get('/pos/sales/{id}', [\App\Http\Controllers\RaOperationsController::class, 'receipt'])->name('ra.sales.show');
    Route::middleware(\App\Http\Middleware\RaRequireShopFeature::class.':repair-packaging')
        ->controller(\App\Http\Controllers\RaRepairPackagingController::class)->group(function () {
            Route::get('/pos/postal-packaging', 'index')->name('ra.packaging.index');
            Route::middleware(\App\Http\Middleware\RaResolveRepairSlug::class)->group(function () {
                Route::get('/pos/repairs/{id}/packaging', 'show')->name('ra.packaging.show');
                Route::post('/pos/repairs/{id}/packaging', 'update')->name('ra.packaging.update');
            });
        });
    Route::get('/pos/repairs', [\App\Http\Controllers\RaOperationsController::class, 'repairs'])->name('ra.repairs');
    Route::post('/pos/repairs', [\App\Http\Controllers\RaOperationsController::class, 'createRepair'])->name('ra.repairs.create');
    Route::get('/pos/repairs/{id}', [\App\Http\Controllers\RaOperationsController::class, 'repairDetail'])->name('ra.repairs.show')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
    Route::patch('/pos/repairs/{id}/status', [\App\Http\Controllers\RaOperationsController::class, 'updateRepairStatus'])->name('ra.repairs.status')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
    Route::patch('/pos/repairs/{id}/technician', [\App\Http\Controllers\RaOperationsController::class, 'updateRepairTechnician'])->name('ra.repairs.technician')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
    Route::get('/support', [\App\Http\Controllers\RaSupportController::class, 'index'])->name('ra.support');
    Route::post('/support', [\App\Http\Controllers\RaSupportController::class, 'create'])->name('ra.support.create');
    Route::get('/support/{id}', [\App\Http\Controllers\RaSupportController::class, 'show'])->name('ra.support.show');
    Route::post('/support/{id}/reply', [\App\Http\Controllers\RaSupportController::class, 'reply'])->name('ra.support.reply');
});

// Release 1.3 — quick counter repair booking, repair price list and per-branch method toggles.
Route::middleware('auth')->group(function () {
    Route::get('/pos/repairs/fast/new', [\App\Http\Controllers\RaFastRepairController::class, 'quickPage'])->name('ra.fast_repair');
    Route::post('/pos/repairs/fast/new', [\App\Http\Controllers\RaFastRepairController::class, 'quickCreate'])->name('ra.fast_repair.create');
    Route::get('/pos/repairs/services/search', [\App\Http\Controllers\RaFastRepairController::class, 'search'])->name('ra.repair_services.search');
    Route::post('/pos/repairs/services', [\App\Http\Controllers\RaFastRepairController::class, 'createService'])->name('ra.repair_services.create');
    Route::get('/pos/settings/repair-methods', [\App\Http\Controllers\RaFastRepairController::class, 'settings'])->name('ra.repair.settings');
    Route::post('/pos/settings/repair-methods', [\App\Http\Controllers\RaFastRepairController::class, 'saveSettings'])->name('ra.repair.settings.save');
});

// Release 1.4 — owner-controlled optional fields and preferred branch.
Route::middleware('auth')->group(function(){
    Route::get('/pos/settings/stripe', [\App\Http\Controllers\RaStripeSettingsController::class, 'edit'])->name('ra.stripe.settings');
    Route::post('/pos/settings/stripe', [\App\Http\Controllers\RaStripeSettingsController::class, 'save'])->name('ra.stripe.settings.save');
    Route::get('/pos/settings/counter', [\App\Http\Controllers\RaCounterSettingsController::class,'edit'])->name('ra.counter.settings');
    Route::post('/pos/settings/counter', [\App\Http\Controllers\RaCounterSettingsController::class,'save'])->name('ra.counter.settings.save');
});
// Release 1.6 — verified trade repair provider onboarding (append to routes/repair_access.php).
Route::get('/trade/workshop/apply', [\App\Http\Controllers\RaTradeProviderController::class,'applyPublic'])->name('ra.trade.apply');
Route::post('/trade/workshop/apply', [\App\Http\Controllers\RaTradeProviderController::class,'submitPublic'])->middleware('throttle:5,60')->name('ra.trade.apply.submit');
Route::middleware('auth')->group(function(){
 Route::get('/pos/trade/providers', [\App\Http\Controllers\RaTradeProviderController::class,'directory'])->name('ra.trade.directory');
 Route::get('/pos/trade/offer', [\App\Http\Controllers\RaTradeProviderController::class,'myProvider'])->name('ra.trade.mine');
 Route::post('/pos/trade/offer', [\App\Http\Controllers\RaTradeProviderController::class,'submitOwner'])->name('ra.trade.mine.submit');
 Route::get('/admin/trade/providers', [\App\Http\Controllers\RaTradeProviderController::class,'adminIndex'])->name('ra.trade.admin');
 Route::patch('/admin/trade/providers/{id}', [\App\Http\Controllers\RaTradeProviderController::class,'review'])->name('ra.trade.admin.review');
});
// Release 1.7 — append ONCE to routes/repair_access.php, which must already start with <?php.
Route::middleware('auth')->group(function () {
 Route::get('/pos/trade/provider/{id}/settings',[\App\Http\Controllers\RaTradeServicesController::class,'manage'])->name('ra.trade.services.manage');
 Route::post('/pos/trade/provider/{id}/settings',[\App\Http\Controllers\RaTradeServicesController::class,'saveSettings'])->name('ra.trade.services.settings');
 Route::post('/pos/trade/provider/{id}/services',[\App\Http\Controllers\RaTradeServicesController::class,'addService'])->name('ra.trade.services.add');
 Route::patch('/pos/trade/provider/{id}/services/{serviceId}',[\App\Http\Controllers\RaTradeServicesController::class,'toggleService'])->name('ra.trade.services.toggle');
});
// Release 1.8: append ONCE to routes/repair_access.php (already begins with <?php).
Route::middleware('auth')->group(function () {
 Route::get('/pos/trade/notifications', [\App\Http\Controllers\RaTradeNotificationInboxController::class,'index'])->name('ra.trade.notifications.index');
 Route::get('/pos/trade/jobs', [\App\Http\Controllers\RaTradeJobsController::class,'index'])->name('ra.trade.jobs');
 Route::get('/pos/trade/jobs/create/{providerId}', [\App\Http\Controllers\RaTradeJobsController::class,'create'])->name('ra.trade.jobs.create');
 Route::post('/pos/trade/jobs/create/{providerId}', [\App\Http\Controllers\RaTradeJobsController::class,'store'])->name('ra.trade.jobs.store');
 Route::get('/pos/trade/jobs/{jobId}', [\App\Http\Controllers\RaTradeJobsController::class,'show'])->name('ra.trade.jobs.show');
 Route::post('/pos/trade/jobs/{jobId}/quote', [\App\Http\Controllers\RaTradeJobsController::class,'quote'])->name('ra.trade.jobs.quote');
 Route::post('/pos/trade/jobs/{jobId}/decision', [\App\Http\Controllers\RaTradeJobsController::class,'decision'])->name('ra.trade.jobs.decision');
 Route::post('/pos/trade/jobs/{jobId}/status', [\App\Http\Controllers\RaTradeJobsController::class,'status'])->name('ra.trade.jobs.status');
 Route::post('/pos/trade/jobs/{jobId}/note', [\App\Http\Controllers\RaTradeJobsController::class,'note'])->name('ra.trade.jobs.note');
 Route::post('/pos/trade/notifications/{notificationId}/read', [\App\Http\Controllers\RaTradeJobsController::class,'markRead'])->name('ra.trade.notifications.read');
});
// Release 1.9 catalogue; append once to routes/repair_access.php
Route::middleware('auth')->prefix('pos/catalog')->name('ra.catalog.')->group(function(){
 Route::get('/',[\App\Http\Controllers\RaCatalogueController::class,'index'])->name('index');
 Route::post('/categories',[\App\Http\Controllers\RaCatalogueController::class,'category'])->name('category');
 Route::post('/devices',[\App\Http\Controllers\RaCatalogueController::class,'device'])->name('device');
 Route::post('/repairs',[\App\Http\Controllers\RaCatalogueController::class,'repair'])->name('repair');
 Route::post('/products',[\App\Http\Controllers\RaCatalogueController::class,'product'])->name('product');
 Route::patch('/products/{id}',[\App\Http\Controllers\RaCatalogueController::class,'updateProduct'])->name('product.update');
 Route::post('/buy-intakes',[\App\Http\Controllers\RaCatalogueController::class,'intake'])->name('intake');
});

// Release 1.9.2: add these once to routes/repair_access.php (already includes <?php).
Route::middleware('auth')->prefix('pos/catalog')->name('ra.catalog.')->group(function () {
 Route::patch('/categories/{id}', [\App\Http\Controllers\RaCatalogueController::class,'updateCategory'])->name('category.update');
 Route::delete('/categories/{id}', [\App\Http\Controllers\RaCatalogueController::class,'deleteCategory'])->name('category.delete');
 Route::patch('/devices/{id}', [\App\Http\Controllers\RaCatalogueController::class,'updateDevice'])->name('device.update');
 Route::delete('/devices/{id}', [\App\Http\Controllers\RaCatalogueController::class,'deleteDevice'])->name('device.delete');
 Route::patch('/repairs/{id}', [\App\Http\Controllers\RaCatalogueController::class,'updateRepair'])->name('repair.update');
 Route::delete('/repairs/{id}', [\App\Http\Controllers\RaCatalogueController::class,'deleteRepair'])->name('repair.delete');
 Route::delete('/products/{id}', [\App\Http\Controllers\RaCatalogueController::class,'deleteProduct'])->name('product.delete');
});
// Release 1.9.4 — register once in routes/repair_access.php (already inside PHP).
Route::middleware('auth')->prefix('pos/catalog-manager')->name('ra.catalog2.')->group(function () {
 Route::get('/',[\App\Http\Controllers\RaCatalogueLibraryController::class,'home'])->name('home');
 Route::get('/devices',[\App\Http\Controllers\RaCatalogueLibraryController::class,'library'])->name('library');
 Route::post('/types',[\App\Http\Controllers\RaCatalogueLibraryController::class,'typeSave'])->name('type.save');
 Route::post('/brands',[\App\Http\Controllers\RaCatalogueLibraryController::class,'brandSave'])->name('brand.save');
 Route::post('/series',[\App\Http\Controllers\RaCatalogueLibraryController::class,'seriesSave'])->name('series.save');
 Route::post('/order-setting',[\App\Http\Controllers\RaCatalogueLibraryController::class,'orderSetting'])->middleware('throttle:30,1')->name('order.setting');
 Route::post('/series-setting',[\App\Http\Controllers\RaCatalogueLibraryController::class,'seriesSetting'])->middleware('throttle:20,1')->name('series.setting');
 Route::post('/models',[\App\Http\Controllers\RaCatalogueLibraryController::class,'modelSave'])->name('model.save');
 Route::delete('/{kind}/{id}',[\App\Http\Controllers\RaCatalogueLibraryController::class,'remove'])->where('kind','types|brands|models')->name('remove');
 Route::get('/accessories',[\App\Http\Controllers\RaCatalogueLibraryController::class,'accessories'])->name('accessories');
 Route::post('/accessories/{productId}/compatibility',[\App\Http\Controllers\RaCatalogueLibraryController::class,'compatibilitySave'])->name('compatibility.save');
});

// Release 1.9.5A (append ONCE within existing PHP route file; no opening <?php).
Route::middleware('auth')->prefix('pos/catalog-manager')->name('ra.catalog2.')->group(function () {
 Route::get('/category-images', [\App\Http\Controllers\RaCatalogueMediaController::class,'categories'])->name('category.images');
 Route::get('/repairs', [\App\Http\Controllers\RaCatalogueRepairManagerController::class,'index'])->name('repairs');
 Route::post('/images/{kind}/{id}', [\App\Http\Controllers\RaCatalogueMediaController::class,'save'])->where('kind','type|brand|model|category')->name('image.save');
 Route::delete('/images/{kind}/{id}', [\App\Http\Controllers\RaCatalogueMediaController::class,'remove'])->where('kind','type|brand|model|category')->name('image.remove');
});

// Release 1.9.5B: add exactly once to routes/repair_access.php (which already has <?php).
Route::middleware('auth')->get('/pos/catalog-manager/image-file/{kind}/{id}',[\App\Http\Controllers\RaCatalogueMediaController::class,'show'])->where('kind','type|brand|model|category')->name('ra.catalog2.image.show');

// Release 1.9.5C - append once to existing routes/repair_access.php (which already starts with <?php).
Route::middleware('auth')->prefix('pos/catalog-manager/buy')->name('ra.retail.')->group(function () {
 Route::get('/', [\App\Http\Controllers\RaRetailCatalogueController::class,'index'])->name('index');
 Route::post('/', [\App\Http\Controllers\RaRetailCatalogueController::class,'store'])->name('store');
 Route::patch('/{id}', [\App\Http\Controllers\RaRetailCatalogueController::class,'update'])->whereNumber('id')->name('update');
 Route::patch('/{id}/archive', [\App\Http\Controllers\RaRetailCatalogueController::class,'archive'])->whereNumber('id')->name('archive');
 Route::get('/{id}/image', [\App\Http\Controllers\RaRetailCatalogueController::class,'image'])->whereNumber('id')->name('image');
});

// Release 1.9.5D. Append only once inside routes/repair_access.php.
Route::middleware('auth')->prefix('pos/catalog-manager/buy')->name('ra.retail.')->group(function () {
 Route::post('/{id}/junk', [\App\Http\Controllers\RaRetailCatalogueController::class,'moveToJunk'])->whereNumber('id')->name('junk');
 Route::post('/{id}/restore', [\App\Http\Controllers\RaRetailCatalogueController::class,'restoreJunk'])->whereNumber('id')->name('restore');
 Route::delete('/{id}/permanent', [\App\Http\Controllers\RaRetailCatalogueController::class,'permanentDelete'])->whereNumber('id')->name('permanent');
});

// Release 1.9.5F Phase 1. Controller enforces tenant and role authorization.
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::patch('/pos/catalog-manager/repairs/{id}/website', [\App\Http\Controllers\RaCatalogueController::class,'repairWebsiteVisibility'])->whereNumber('id')->name('ra.catalog.repair.website');
 \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/repairs/{id}/junk', [\App\Http\Controllers\RaCounterRepairJunkController::class,'junk'])->name('ra.counter-junk.move');
 \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/repairs/{id}/restore', [\App\Http\Controllers\RaCounterRepairJunkController::class,'restore'])->name('ra.counter-junk.restore');
 \Illuminate\Support\Facades\Route::delete('/pos/catalog-manager/repairs/{id}/permanent', [\App\Http\Controllers\RaCounterRepairJunkController::class,'permanent'])->name('ra.counter-junk.permanent');
});

// Release 1.9.5G2 — modern accessory management (no migration)
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/catalog-manager/accessories/manage',[\App\Http\Controllers\RaAccessoryManageController::class,'index'])->name('ra.accessory.manage');
    \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/accessories/manage',[\App\Http\Controllers\RaAccessoryManageController::class,'store'])->name('ra.accessory.store');
    \Illuminate\Support\Facades\Route::patch('/pos/catalog-manager/accessories/manage/{id}',[\App\Http\Controllers\RaAccessoryManageController::class,'update'])->name('ra.accessory.update');
    \Illuminate\Support\Facades\Route::get('/pos/catalog-manager/accessories/manage/{id}/image',[\App\Http\Controllers\RaAccessoryManageController::class,'image'])->name('ra.accessory.image');
});

// Release 1.9.5G, accessory-only junk management. Existing catalogue routes are unchanged.
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/catalog-manager/accessories/junk', [\App\Http\Controllers\RaAccessoryJunkController::class,'index'])->name('ra.accessory-junk.index');
    \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/accessories/{id}/junk', [\App\Http\Controllers\RaAccessoryJunkController::class,'junk'])->name('ra.accessory-junk.move');
    \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/accessories/{id}/restore', [\App\Http\Controllers\RaAccessoryJunkController::class,'restore'])->name('ra.accessory-junk.restore');
    \Illuminate\Support\Facades\Route::delete('/pos/catalog-manager/accessories/{id}/permanent', [\App\Http\Controllers\RaAccessoryJunkController::class,'permanent'])->name('ra.accessory-junk.permanent');
});

// Release 1.9.5H: independent Sell To Us valuation catalogue. Append once, no <?php tag.
\Illuminate\Support\Facades\Route::middleware('auth')->prefix('pos/catalog-manager/sell')->name('ra.sell.')->group(function () {
    \Illuminate\Support\Facades\Route::get('/', [\App\Http\Controllers\RaSellValuationController::class,'index'])->name('index');
    \Illuminate\Support\Facades\Route::post('/', [\App\Http\Controllers\RaSellValuationController::class,'store'])->name('store');
    \Illuminate\Support\Facades\Route::patch('/{id}', [\App\Http\Controllers\RaSellValuationController::class,'update'])->whereNumber('id')->name('update');
    \Illuminate\Support\Facades\Route::post('/{id}/junk', [\App\Http\Controllers\RaSellValuationController::class,'junk'])->whereNumber('id')->name('junk');
    \Illuminate\Support\Facades\Route::post('/{id}/restore', [\App\Http\Controllers\RaSellValuationController::class,'restore'])->whereNumber('id')->name('restore');
    \Illuminate\Support\Facades\Route::delete('/{id}/permanent', [\App\Http\Controllers\RaSellValuationController::class,'permanent'])->whereNumber('id')->name('permanent');
});


require __DIR__.'/ra_trade_conditions.php';

// Release 1.9.5I — read-only aggregate; mutations use existing module routes.
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/catalog-manager/junk', [\App\Http\Controllers\RaUniversalJunkController::class,'index'])->name('ra.junk.index');

// Release 1.9.5J — add once. Names only; repair prices remain per-model, per-shop.
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/catalog-manager/categories',[\App\Http\Controllers\RaCategoryManagerController::class,'index'])->name('ra.category.manager');
 \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/repair-type-names',[\App\Http\Controllers\RaRepairTypeNameController::class,'store'])->name('ra.repair-type-name.store');
});

// Add once to routes/repair_access.php; the controller applies tenant and role checks.
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/categories/{id}/junk',[\App\Http\Controllers\RaCategoryJunkController::class,'move'])->name('ra.category.junk');
  // K03-K04 CATEGORY BULK RESTORE v1; same shop, owner/manager, POST+CSRF only.
  \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/categories/bulk-restore',[\App\Http\Controllers\RaCategoryBulkRestoreController::class,'restore'])->name('ra.category.bulk-restore');
 \Illuminate\Support\Facades\Route::post('/pos/catalog-manager/categories/{id}/restore',[\App\Http\Controllers\RaCategoryJunkController::class,'restore'])->name('ra.category.restore');
 \Illuminate\Support\Facades\Route::delete('/pos/catalog-manager/categories/{id}/permanent',[\App\Http\Controllers\RaCategoryJunkController::class,'permanent'])->name('ra.category.permanent');
});

require __DIR__.'/financial-test-admin-routes.php';


// FINANCIAL R1 READ-ONLY ROUTES
Route::middleware('auth')->group(function () {
    Route::get('/pos/financial',
        [\App\Http\Controllers\RaFinancialController::class, 'dashboard']
    )->name('ra.financial');

    Route::get('/pos/returns',
        [\App\Http\Controllers\RaReturnsController::class, 'index']
    )->name('ra.returns.index');

    Route::get('/pos/financial/cash/{id}/report',
        [\App\Http\Controllers\RaRetailCashController::class, 'show']
    )->whereNumber('id')->name('ra.financial.cash.report');
});


// FINANCIAL R1 RETURN WRITE ROUTES
Route::middleware('auth')->group(function () {
    Route::post('/pos/returns',
        [\App\Http\Controllers\RaReturnsController::class, 'store']
    )->name('ra.returns.store');

    Route::post('/pos/returns/{id}/approve',
        [\App\Http\Controllers\RaReturnsController::class, 'approve']
    )->whereNumber('id')->name('ra.returns.approve');
});


// RETURN POLICY SETTINGS R1
Route::middleware('auth')->post(
    '/pos/financial/return-policy',
    [\App\Http\Controllers\RaFinancialController::class, 'saveReturnPolicy']
)->name('ra.financial.policy.save');


// RETURN REJECTION R7
Route::middleware('auth')->post(
    '/pos/returns/{id}/reject',
    [\App\Http\Controllers\RaFinancialController::class, 'rejectReturn']
)->whereNumber('id')->name('ra.returns.reject');



// RETURN CONDITION INSPECTION R9
Route::middleware('auth')->post(
    '/pos/returns/lines/{id}/condition',
    [\App\Http\Controllers\RaReturnsController::class, 'inspectCondition']
)->whereNumber('id')->name('ra.returns.condition');



// FINANCIAL OPERATIONS ROUTES R13
// Disabled by default until financial integration tests pass.
if (config('ra_financial.actions_enabled', false)) {
    Route::middleware('auth')->group(function () {
        Route::post('/pos/returns/{id}/refund-request',
            [\App\Http\Controllers\RaReturnsController::class, 'refund'])
            ->whereNumber('id')->name('ra.financial.refund.request');

        Route::post('/pos/refunds/{id}/cancel',
            [\App\Http\Controllers\RaReturnsController::class, 'cancelRefund'])
            ->whereNumber('id')->name('ra.financial.refund.cancel');

        Route::post('/pos/refunds/{id}/complete',
            [\App\Http\Controllers\RaFinancialController::class, 'completeRefund'])
            ->whereNumber('id')->name('ra.financial.refund.complete');

        Route::post('/pos/returns/lines/{id}/disposition',
            [\App\Http\Controllers\RaFinancialController::class, 'inspectReturnLine'])
            ->whereNumber('id')->name('ra.financial.disposition');

        Route::post('/pos/sales/{id}/void-request',
            [\App\Http\Controllers\RaFinancialController::class, 'requestVoid'])
            ->whereNumber('id')->name('ra.financial.void.request');

        Route::post('/pos/financial/cash/open',
            [\App\Http\Controllers\RaFinancialController::class, 'openCash'])
            ->name('ra.financial.cash.open');

        Route::post('/pos/financial/cash/{id}/close',
            [\App\Http\Controllers\RaFinancialController::class, 'closeCash'])
            ->whereNumber('id')->name('ra.financial.cash.close');

        Route::post('/pos/financial/cash/movements',
            [\App\Http\Controllers\RaRetailCashController::class, 'store'])
            ->name('ra.financial.cash.movements.store');

        Route::get('/pos/financial/reconciliation',
            [\App\Http\Controllers\RaFinancialController::class, 'reconciliation'])
            ->name('ra.financial.reconciliation');
    });
}

// P13 SUPPLIER PURCHASE ORDERS - ADDITIVE
Route::middleware('auth')->group(function () {
    Route::get('/pos/purchase-orders', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'index'])->name('ra.po.index');
    Route::post('/pos/purchase-orders/suppliers', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'supplier'])->name('ra.po.supplier');
    Route::post('/pos/purchase-orders', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'create'])->name('ra.po.create');
    Route::get('/pos/purchase-orders/{id}', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'show'])->whereNumber('id')->name('ra.po.show');
    Route::post('/pos/purchase-orders/{id}/status', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'status'])->whereNumber('id')->name('ra.po.status');
    Route::post('/pos/purchase-orders/{id}/expected-delivery', [\App\Http\Controllers\RaPurchaseOrdersController::class, 'expectedDelivery'])->whereNumber('id')->name('ra.po.expected-delivery');
});

// P14 GOODS RECEIVING - ADDITIVE
// P14 GOODS RECEIVING - ADDITIVE
Route::middleware('auth')->group(function () {
    Route::get('/pos/purchase-orders/{id}/receive', [\App\Http\Controllers\RaGoodsReceivingController::class, 'show'])->whereNumber('id')->name('ra.grn.show');
    Route::post('/pos/purchase-orders/{id}/receive', [\App\Http\Controllers\RaGoodsReceivingController::class, 'receive'])->whereNumber('id')->name('ra.grn.receive');
    Route::post('/pos/purchase-orders/{id}/receive/bulk-check', [\App\Http\Controllers\RaGoodsReceivingController::class, 'bulkCheck'])->whereNumber('id')->middleware('throttle:60,1')->name('ra.grn.bulk_check');
    Route::post('/pos/purchase-orders/{id}/receive/bulk', [\App\Http\Controllers\RaGoodsReceivingController::class, 'bulkReceive'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.grn.bulk_receive');
});

// P14 SUPPLIER RMA - ADDITIVE
// P14 SUPPLIER RMA - ADDITIVE
Route::middleware('auth')->group(function () {
 Route::get('/pos/purchase-orders/{id}/returns', [\App\Http\Controllers\RaSupplierRmaController::class,'index'])->whereNumber('id')->name('ra.rma.index');
 Route::post('/pos/purchase-orders/{id}/returns', [\App\Http\Controllers\RaSupplierRmaController::class,'requestRma'])->whereNumber('id')->name('ra.rma.request');
 Route::post('/pos/purchase-orders/{id}/returns/{rmaId}/decision', [\App\Http\Controllers\RaSupplierRmaController::class,'decision'])->whereNumber('id')->whereNumber('rmaId')->name('ra.rma.decision');
 Route::post('/pos/purchase-orders/{id}/returns/{rmaId}/dispatch', [\App\Http\Controllers\RaSupplierRmaController::class,'dispatch'])->whereNumber('id')->whereNumber('rmaId')->name('ra.rma.dispatch');
});

// P15 Stock Controls (scoped controller)
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
  \Illuminate\Support\Facades\Route::get('/pos/stock-controls',[\App\Http\Controllers\RaStockControlsController::class,'index'])->name('ra.stock.index');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/threshold',[\App\Http\Controllers\RaStockControlsController::class,'threshold'])->name('ra.stock.threshold');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/count',[\App\Http\Controllers\RaStockControlsController::class,'countCreate'])->name('ra.stock.count.create');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/count/{id}/post',[\App\Http\Controllers\RaStockControlsController::class,'countPost'])->name('ra.stock.count.post');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/transfer',[\App\Http\Controllers\RaStockControlsController::class,'transferCreate'])->name('ra.stock.transfer.create');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/transfer/{id}/dispatch',[\App\Http\Controllers\RaStockControlsController::class,'transferDispatch'])->name('ra.stock.transfer.dispatch');
  \Illuminate\Support\Facades\Route::post('/pos/stock-controls/transfer/{id}/receive',[\App\Http\Controllers\RaStockControlsController::class,'transferReceive'])->name('ra.stock.transfer.receive');
});

// P16 READ ONLY TAX REVIEW
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/tax-review', [\App\Http\Controllers\RaTaxReviewController::class,'index'])->name('ra.tax.review');

// P16 Phase 2 owner-only tax preferences (does not change checkout)
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/tax-settings',[\App\Http\Controllers\RaTaxSettingsController::class,'index'])->name('ra.tax.settings');
 \Illuminate\Support\Facades\Route::post('/pos/tax-settings',[\App\Http\Controllers\RaTaxSettingsController::class,'save'])->name('ra.tax.settings.save');
});

// P16 Phase 3 evidence registry
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/margin-evidence',[\App\Http\Controllers\RaMarginEvidenceController::class,'index'])->name('ra.tax.margin.index');
 \Illuminate\Support\Facades\Route::post('/pos/margin-evidence',[\App\Http\Controllers\RaMarginEvidenceController::class,'store'])->name('ra.tax.margin.store');
\Illuminate\Support\Facades\Route::post('/pos/margin-evidence/{id}/review',[\App\Http\Controllers\RaMarginEvidenceController::class,'review'])->name('ra.tax.margin.review');
});

// P16 branch-level tax preferences (does not modify checkout)
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/branch-tax-settings',[\App\Http\Controllers\RaBranchTaxController::class,'index'])->name('ra.tax.branch.index');
 \Illuminate\Support\Facades\Route::post('/pos/branch-tax-settings',[\App\Http\Controllers\RaBranchTaxController::class,'save'])->name('ra.tax.branch.save');
});

// P16: Read-only margin scheme posting preflight
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/margin-preflight',[\App\Http\Controllers\RaMarginPreflightController::class,'index'])->name('ra.tax.preflight');

// P17 scoped read-only reports
Route::middleware('auth')->get('/pos/reports', [\App\Http\Controllers\RaReportsController::class, 'index'])->name('ra.reports');

// P18 browser hardware integration (shop/branch-scoped, read-only).
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/hardware', [\App\Http\Controllers\RaHardwareController::class, 'index'])->name('ra.hardware');

// R03 quote revisions and customer decision recording — additive.
Route::middleware('auth')->group(function () {
 Route::get('/pos/repair-quotes',[\App\Http\Controllers\RaRepairQuoteController::class,'index'])->name('ra.repair_quotes.index');
 Route::get('/pos/repair-quotes/{id}',[\App\Http\Controllers\RaRepairQuoteController::class,'show'])->name('ra.repair_quotes.show')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
 Route::post('/pos/repair-quotes/{id}',[\App\Http\Controllers\RaRepairQuoteController::class,'create'])->name('ra.repair_quotes.create')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
 Route::post('/pos/repair-quotes/{id}/versions/{version}/decision',[\App\Http\Controllers\RaRepairQuoteController::class,'decide'])->whereNumber('version')->name('ra.repair_quotes.decide')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
});

// R04/R05: scoped repair workbench and diagnostics (additive)
Route::middleware('auth')->group(function(){
 Route::get('/pos/repair-board',[\App\Http\Controllers\RaRepairWorkbenchController::class,'board'])->name('ra.repair_board');
 Route::get('/pos/repairs/{id}/diagnostics',[\App\Http\Controllers\RaRepairWorkbenchController::class,'diagnostics'])->name('ra.repair_diag.show')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
 Route::post('/pos/repairs/{id}/diagnostics',[\App\Http\Controllers\RaRepairWorkbenchController::class,'save'])->name('ra.repair_diag.save')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
});

// R06 Parts usage and R07 safe invoice preview
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/repairs/{id}/parts-invoice',[\App\Http\Controllers\RaRepairPartsInvoiceController::class,'show'])->name('ra.repair.parts_invoice')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/parts-issue',[\App\Http\Controllers\RaRepairPartsInvoiceController::class,'issue'])->name('ra.repair.parts.issue')->middleware(\App\Http\Middleware\RaResolveRepairSlug::class);
});


// RA R07 R08 ONLINE AND WARRANTY 20261028
// R08 POS-only: public /repair-request endpoints removed intentionally.
\Illuminate\Support\Facades\Route::middleware(['auth','throttle:20,1'])->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/repair-requests', [\App\Http\Controllers\RaPublicRepairRequestController::class,'create'])->name('ra.pos_repair_requests.create');
 \Illuminate\Support\Facades\Route::post('/pos/repair-requests', [\App\Http\Controllers\RaPublicRepairRequestController::class,'store'])->name('ra.pos_repair_requests.store');
});
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/online-repair-requests', [\App\Http\Controllers\RaPublicRepairRequestController::class,'index'])->name('ra.online_requests.index');
 \Illuminate\Support\Facades\Route::post('/pos/online-repair-requests/{id}/review', [\App\Http\Controllers\RaPublicRepairRequestController::class,'review'])->name('ra.online_requests.review');
 \Illuminate\Support\Facades\Route::get('/pos/repairs/{id}/warranty-claims', [\App\Http\Controllers\RaWarrantyClaimController::class,'show'])->middleware(\App\Http\Middleware\RaResolveRepairSlug::class)->name('ra.warranty.claim.show');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/warranty-claims', [\App\Http\Controllers\RaWarrantyClaimController::class,'store'])->middleware(\App\Http\Middleware\RaResolveRepairSlug::class)->name('ra.warranty.claim.store');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/warranty-claims/{claim}/assign', [\App\Http\Controllers\RaWarrantyClaimController::class,'assign'])->middleware(\App\Http\Middleware\RaResolveRepairSlug::class)->name('ra.warranty.claim.assign');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/warranty-claims/{claim}/review', [\App\Http\Controllers\RaWarrantyClaimController::class,'review'])->middleware(\App\Http\Middleware\RaResolveRepairSlug::class)->name('ra.warranty.claim.review');
});

// R10 — Repair notifications; tenant/branch authorization inside controller.
Route::middleware('auth')->get('/pos/repair-notifications', [\App\Http\Controllers\RaRepairNotificationsController::class,'index'])->name('ra.repair_notifications.index');

// R10 Phase 2: per-staff read acknowledgement, tenant checked inside controller.
Route::middleware('auth')->post('/pos/repair-notifications/{eventId}/read', [\App\Http\Controllers\RaRepairNotificationsController::class, 'markRead'])->whereNumber('eventId')->name('ra.repair_notifications.read');

// R10 opt-in customer status emails; all permissions checked again inside controller.
Route::middleware('auth')->group(function () {
 Route::get('/pos/repair-email', [\App\Http\Controllers\RaRepairEmailController::class, 'index'])->name('ra.repair_email.index');
 Route::post('/pos/repair-email', [\App\Http\Controllers\RaRepairEmailController::class, 'save'])->name('ra.repair_email.save');
});

// T04/T06 approved provider coverage / terms — additive
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/trade/provider/{id}/coverage', [\App\Http\Controllers\RaTradeCoverageController::class, 'index'])->whereNumber('id')->name('ra.trade.coverage.index');
 \Illuminate\Support\Facades\Route::post('/pos/trade/provider/{id}/coverage', [\App\Http\Controllers\RaTradeCoverageController::class, 'save'])->whereNumber('id')->name('ra.trade.coverage.save');
});

// F22 read-only review route
require __DIR__.'/ra_f22_routes.php';

// RA P23 procurement overview
require __DIR__ . '/ra_p23_routes.php';

// RA W26 Wholesale supplier application and manual admin review
require __DIR__ . '/ra_w26_routes.php';

// RA W27 catalogue pilot
require __DIR__ . '/ra_w27_routes.php';

// W28 non-binding wholesale order enquiries
require __DIR__ . '/ra_w28_routes.php';
// W31 reviewed indicative bulk-price tiers
require __DIR__ . '/ra_w31_routes.php';
// W32 manual handover notes (non-financial)
require __DIR__ . '/ra_w32_routes.php';
// W33 non-financial workflow
require __DIR__ . '/ra_w33_routes.php';
// W34 non-financial workflow
require __DIR__ . '/ra_w34_routes.php';
// W42 supplier-reported quantities
require __DIR__ . '/ra_w42_routes.php';
// W43 received-handover feedback moderation
require __DIR__ . '/ra_w43_routes.php';
// W44 nonbinding multi-supplier enquiry cart
require __DIR__ . '/ra_w44_routes.php';
// W45 proposed payment terms discussion — not financial posting
require __DIR__ . '/ra_w45_routes.php';
// W46 nonposting indicative fee estimates — not financial posting
require __DIR__ . '/ra_w46_routes.php';
// W47 administrative reconciliation evidence — not payment posting
require __DIR__ . '/ra_w47_routes.php';
// W48 buyer inspection evidence, no actual GRN
require __DIR__ . '/ra_w48_routes.php';
// W49 PO linkage, no actual GRN
require __DIR__ . '/ra_w49_routes.php';
// W50 safe unused branch permanent delete
require __DIR__ . '/ra_w50_routes.php';
// W51 guided native draft PO readiness, no GRN post
require __DIR__ . '/ra_w51_routes.php';
// W52 read-only goods receipt readiness
require __DIR__ . '/ra_w52_routes.php';
// W54 supplier CSV quantity import
require __DIR__ . '/ra_w54_routes.php';
// W55 nonposting availability/exposure dashboard
require __DIR__ . '/ra_w55_routes.php';
// W58 read-only launch readiness
require __DIR__ . '/ra_w58_routes.php';
// W61 approved supplier listing visibility switch
require __DIR__ . '/ra_w61_routes.php';
// W63 - W04 Wholesale Marketplace Home
require __DIR__ . '/ra_w63_routes.php';
// W65 / W05 Parts filters
require __DIR__ . '/ra_w65_routes.php';
// W66 / W06 Accessories filters
require __DIR__ . '/ra_w66_routes.php';
// W67 / W07 product cards & details
require __DIR__ . '/ra_w67_routes.php';
// W68 / W07 moderated private product images
require __DIR__ . '/ra_w68_routes.php';
// W75 read-only owner VOID impact review
require __DIR__ . '/ra_w75_routes.php';
// W76 owner-only read-only financial conflict detail
require __DIR__ . '/ra_w76_routes.php';
// W77 Owner clean-sale request with staging-only POST
require __DIR__ . '/ra_w77_routes.php';
// W77.2 owner-only sale selector, read-only
require __DIR__ . '/ra_w772_routes.php';
// W79 printable transfer handover (GET-only)
require __DIR__ . '/ra_w79_routes.php';
// W81 Repair Lifecycle Hub (read-only)
require __DIR__.'/ra_w81_routes.php';
// W82 repair QC and customer handover (MySQL migration separate)
require __DIR__.'/ra_w82_routes.php';
// W86 repair settlement evidence (read-only)
require __DIR__.'/ra_w86_routes.php';
// W89 explicit repair-sale evidence (manual review, not proof of payment)
require __DIR__.'/ra_w89_routes.php';
// W90 read-only financial reconciliation evidence (never payment clearance)
require __DIR__.'/ra_w90_routes.php';
// W91 Repair Review Hub navigation only, read-only
require __DIR__.'/ra_w91_routes.php';
// W93 read-only repair settlement blocker analysis; never payment clearance
require __DIR__.'/ra_w93_routes.php';
// W94 repair draft charge snapshots — not issued invoice, payments, or handover
require __DIR__.'/ra_w94_routes.php';
// W95 internal repair receipt evidence — NOT final settlement/handover
require __DIR__.'/ra_w95_routes.php';
// W96 verified receipt reversal EVIDENCE only; never a processed refund or handover
require __DIR__.'/ra_w96_routes.php';
// W97 read-only financial evidence reconciliation (not settlement)
require __DIR__.'/ra_w97_routes.php';
// W98: ten read-only repair operations queues
require __DIR__.'/ra_w98_routes.php';
// W99 customer quote-decision evidence (second Owner review)
require __DIR__.'/ra_w99_routes.php';

require __DIR__.'/ra_w128_website_apis.php';
require __DIR__.'/ra_manage_features.php';
require __DIR__.'/ra_migration_preflight.php';
require __DIR__.'/ra_switch_import.php';

Route::middleware('auth')->controller(\App\Http\Controllers\RaMasterCatalogueController::class)->group(function () {
    Route::get('/admin/master-catalogue','manage')->name('ra.master.manage');
    Route::post('/admin/master-catalogue','save')->name('ra.master.save');
    Route::post('/admin/master-catalogue/{id}/publish','publish')->whereNumber('id')->name('ra.master.publish');
    Route::middleware(\App\Http\Middleware\RaRequireShopFeature::class.':shared-catalogue')->group(function () {
        Route::get('/pos/master-catalogue','browse')->name('ra.master.available');
        Route::post('/pos/master-catalogue/{id}/enable','enable')->whereNumber('id')->name('ra.master.enable');
    });
});


Route::middleware(['auth', \App\Http\Middleware\RaRequireShopFeature::class.':royal-mail'])
    ->prefix('pos/settings/royal-mail')->name('ra.royal-mail.')
    ->controller(\App\Http\Controllers\RaRoyalMailSettingsController::class)
    ->group(function () {
        Route::get('/', 'show')->name('settings');
        Route::put('/', 'connect')->middleware('throttle:12,1')->name('connect');
        Route::post('/test', 'refresh')->middleware('throttle:12,1')->name('refresh');
        Route::delete('/', 'disconnect')->name('disconnect');
    });

Route::middleware(['auth', \App\Http\Middleware\RaRequireShopFeature::class.':royal-mail'])
    ->prefix('pos/sales/{id}/royal-mail')->where(['id' => '[0-9]+'])->name('ra.royal-mail.')
    ->controller(\App\Http\Controllers\RaRoyalMailSaleController::class)
    ->group(function () {
        Route::get('/', 'show')->name('sale');
        Route::post('/', 'submit')->middleware('throttle:12,1')->name('submit');
        Route::post('/refresh', 'refresh')->middleware('throttle:12,1')->name('tracking');
        Route::get('/label', 'label')->middleware('throttle:12,1')->name('label');
    });

// Customer Support v1: POS staff inbox, separate from platform /support.
Route::middleware('auth')->prefix('pos/customer-support')->controller(\App\Http\Controllers\RaCustomerSupportStaffController::class)->group(function () {
    Route::get('/', 'index')->name('ra.customer-support.staff');
    Route::get('{id}', 'show')->whereNumber('id')->name('ra.customer-support.staff.show');
    Route::post('{id}/reply', 'reply')->whereNumber('id')->name('ra.customer-support.staff.reply');
});

// Public catalogue images on the shared staff gateway use the ordinary authenticated shop session.
Route::get('/pos/published-catalogue/{shop}/{kind}/{filename}', \App\Http\Controllers\RaStaffPublishedCatalogueImageController::class)
    ->middleware('auth')->whereNumber('shop')->where('kind', '[A-Za-z0-9_-]+')
    ->where('filename', '[A-Za-z0-9_-]+\.(?i:jpe?g|png|webp)')->name('ra.staff.published_catalogue');

require __DIR__.'/ra_dedicated_storefront.php';

require __DIR__.'/shop-repair-quotations.php';
