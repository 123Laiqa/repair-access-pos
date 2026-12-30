<?php

use App\Http\Controllers\RaPhoneAccountsController as A;
use App\Http\Controllers\RaPhoneTradeController as C;
use App\Http\Controllers\RaPhonePlacesController as P;
use App\Http\Controllers\RaPhoneExtrasController as X;
use Illuminate\Support\Facades\Route;

// Phones by IMEI for bulk traders. Every address answers 404 for a shop that config/ra_phone_trade.php does not name.
Route::middleware('auth')->prefix('pos/phones')->controller(C::class)->group(function () {
    Route::get('/', 'stock')->name('ra.phones');
    Route::get('/items', 'items')->name('ra.phones.items');
    Route::post('/unit/{id}', 'edit')->whereNumber('id')->middleware('throttle:240,1,ra-phones-edit')->name('ra.phones.edit');
    Route::get('/add', 'add')->name('ra.phones.add');
    Route::get('/add/example', 'example')->name('ra.phones.example');
    Route::get('/add/lookup', 'lookup')->middleware('throttle:240,1,ra-phones-find')->name('ra.phones.lookup');
    Route::post('/add/check', 'check')->middleware('throttle:60,1,ra-phones-check')->name('ra.phones.check');
    Route::post('/add', 'save')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.save');
    Route::get('/deliveries', 'deliveries')->name('ra.phones.deliveries');
    Route::get('/deliveries/{id}', 'delivery')->whereNumber('id')->name('ra.phones.delivery');
    Route::post('/deliveries/{id}/margin', 'margin')->whereNumber('id')->middleware('throttle:20,1,ra-phones-margin')->name('ra.phones.margin');
    Route::get('/costs', 'costs')->name('ra.phones.costs');
    Route::post('/costs', 'addCosts')->middleware('throttle:60,1,ra-phones-cost')->name('ra.phones.costs.save');
    Route::delete('/costs/{id}', 'removeCost')->whereNumber('id')->middleware('throttle:60,1,ra-phones-cost')->name('ra.phones.costs.delete');
    Route::get('/find', 'find')->name('ra.phones.find');
    Route::post('/labels', 'labels')->middleware('throttle:60,1,ra-phones-labels')->name('ra.phones.labels');
    Route::get('/sale', 'sale')->name('ra.phones.sale');
    Route::post('/sale/find', 'saleFind')->middleware('throttle:600,1,ra-phones-scan')->name('ra.phones.sale.find');
    Route::get('/sale/owed', 'saleOwed')->middleware('throttle:240,1,ra-phones-owed')->name('ra.phones.sale.owed');
    Route::post('/sale', 'saleSave')->middleware('throttle:60,1,ra-phones-sale')->name('ra.phones.sale.save');
});

Route::middleware('auth')->prefix('pos/phones')->controller(P::class)->group(function () {
    Route::get('/move', 'moveForm')->name('ra.phones.move');
    Route::post('/move', 'move')->middleware('throttle:120,1,ra-phones-move')->name('ra.phones.move.save');
    Route::get('/moves', 'moves')->name('ra.phones.moves');
    Route::post('/deliveries/{id}', 'deliverySave')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.delivery.save');
    Route::delete('/deliveries/{id}', 'deliveryDelete')->whereNumber('id')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.delivery.delete');
    Route::post('/deliveries/{id}/state', 'deliveryState')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.delivery.state');
    Route::post('/deliveries/{id}/cost', 'deliveryCost')->whereNumber('id')->middleware('throttle:60,1,ra-phones-cost')->name('ra.phones.delivery.cost');
    Route::get('/returns', 'returns')->name('ra.phones.returns');
    Route::get('/returns/{id}', 'returned')->whereNumber('id')->name('ra.phones.returned');
    Route::get('/returns/{id}/pdf', 'returnPdf')->whereNumber('id')->name('ra.phones.returned.pdf');
    Route::post('/returns/{id}/email', 'returnEmail')->whereNumber('id')->middleware('throttle:30,1,ra-invoice-email')->name('ra.phones.returned.email');
    Route::post('/returns/{id}/whatsapp', 'returnWhatsapp')->whereNumber('id')->middleware('throttle:60,1,ra-invoice-wa')->name('ra.phones.returned.whatsapp');
    Route::get('/returns/new/{kind}', 'returnForm')->whereIn('kind', ['customer', 'supplier'])->name('ra.phones.return');
    Route::get('/returns/new/{kind}/check', 'returnAgain')->whereIn('kind', ['customer', 'supplier'])->name('ra.phones.return.again');
    Route::post('/returns/new/{kind}/check', 'returnCheck')->whereIn('kind', ['customer', 'supplier'])->middleware('throttle:60,1,ra-phones-return')->name('ra.phones.return.check');
    Route::post('/returns/new/{kind}', 'returnSave')->whereIn('kind', ['customer', 'supplier'])->middleware('throttle:30,1,ra-phones-return')->name('ra.phones.return.save');
    Route::get('/list', 'tree')->name('ra.phones.tree');
    Route::get('/reorder', 'reorder')->name('ra.phones.reorder');
    Route::post('/reorder', 'reorderSave')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.reorder.save');
    Route::get('/activity', 'activity')->name('ra.phones.activity');
});

Route::middleware('auth')->prefix('pos/phones')->controller(X::class)->group(function () {
    Route::get('/settings', 'settings')->name('ra.phones.settings');
    Route::post('/language', 'language')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.language');
    Route::post('/settings', 'settingsSave')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.settings.save');
    Route::post('/draft', 'draftSave')->middleware('throttle:240,1,ra-phones-draft')->name('ra.phones.draft.save');
    Route::get('/drafts', 'drafts')->name('ra.phones.drafts');
    Route::get('/drafts/{id}/print', 'draftPrint')->whereNumber('id')->name('ra.phones.draft');
    Route::delete('/drafts/{id}', 'draftDelete')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.draft.delete');
    Route::post('/sale/add-phone', 'addPhone')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.sale.add');
    Route::get('/correct/{id}', 'correct')->whereNumber('id')->name('ra.phones.correct');
    Route::post('/correct/{id}', 'correctSave')->whereNumber('id')->middleware('throttle:30,1,ra-phones-return')->name('ra.phones.correct.save');
    Route::get('/trade-in', 'tradeIn')->name('ra.phones.tradein');
    Route::get('/trade-ins', 'tradeIns')->name('ra.phones.tradeins');
    Route::post('/trade-in', 'tradeInSave')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.tradein.save');
    Route::get('/order/example', 'orderExample')->name('ra.phones.order.example');
    Route::post('/order', 'orderSave')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.order');
    Route::get('/order/{id}/pdf', 'orderPdf')->whereNumber('id')->name('ra.phones.order.pdf');
    Route::get('/ask', 'ask')->middleware('throttle:60,1,ra-phones-ask')->name('ra.phones.ask');
    Route::get('/checks', 'checks')->name('ra.phones.checks');
    Route::post('/checks', 'checksFix')->middleware('throttle:20,1,ra-phones-save')->name('ra.phones.checks.fix');
});

Route::middleware('auth')->prefix('pos/phones')->controller(App\Http\Controllers\RaPhoneMoreController::class)->group(function () {
    Route::get('/levels', 'levels')->name('ra.phones.levels');
    Route::post('/levels', 'levelsSave')->middleware('throttle:240,1,ra-phones-edit')->name('ra.phones.levels.save');
    Route::post('/trade-price', 'tradePrice')->middleware('throttle:240,1,ra-phones-edit')->name('ra.phones.trade-price');
    Route::get('/other-items', 'other')->name('ra.phones.other');
    Route::get('/purchase-orders', 'purchases')->name('ra.phones.purchases');
    Route::post('/favourite', 'favourite')->middleware('throttle:120,1,ra-phones-save')->name('ra.phones.favourite');
    Route::post('/other/labels', 'otherLabels')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.other.labels');
    Route::post('/names', 'nameSave')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.names.save');
    Route::get('/order/{id}/paper', 'orderPaper')->whereNumber('id')->name('ra.phones.order.paper');
    Route::post('/order/{id}/paper', 'orderPaperSave')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.order.paper.save');
    Route::get('/user-activity', 'people')->name('ra.phones.people');
    Route::get('/new', 'news')->name('ra.phones.news');
});
Route::post('/pos/accounts/{id}/remove', [App\Http\Controllers\RaPhoneMoreController::class, 'accountRemove'])->whereNumber('id')->middleware(['auth', 'throttle:30,1,ra-accounts'])->name('ra.accounts.remove');

// Orders from customers. "order" above is an order to a supplier.
Route::middleware('auth')->prefix('pos/phones/orders')->controller(App\Http\Controllers\RaPhoneOrdersController::class)->group(function () {
    Route::get('/', 'index')->name('ra.phones.orders');
    Route::get('/new', 'create')->name('ra.phones.order.new');
    Route::post('/new', 'store')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.order.store');
    Route::get('/example', 'sample')->name('ra.phones.order.sample');
    Route::post('/find', 'find')->middleware('throttle:240,1,ra-phones-order-find')->name('ra.phones.order.find');
    Route::post('/item', 'item')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.order.item');
    Route::post('/file', 'file')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.order.file');
    Route::get('/{id}', 'show')->whereNumber('id')->name('ra.phones.order.show');
    Route::post('/{id}', 'store')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.order.update');
    Route::post('/{id}/state', 'state')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.order.state');
    Route::get('/{id}/print', 'print')->whereNumber('id')->name('ra.phones.order.print');
});

// Repairs, many at a time.
Route::middleware('auth')->prefix('pos/phones/repairs')->controller(App\Http\Controllers\RaPhoneRepairsController::class)->group(function () {
    Route::get('/', 'index')->name('ra.phones.repairs');
    Route::get('/new', 'create')->name('ra.phones.repairs.new');
    Route::post('/new', 'store')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.repairs.store');
    Route::get('/customers', 'bookings')->name('ra.phones.repairs.customers');
    Route::get('/booking/{id}', 'booking')->whereNumber('id')->name('ra.phones.repairs.booking');
    Route::get('/booking/{id}/print', 'paper')->whereNumber('id')->name('ra.phones.repairs.paper');
    Route::post('/labels', 'labels')->middleware('throttle:60,1,ra-phones-labels')->name('ra.phones.repairs.labels');
    Route::get('/scan', 'scan')->name('ra.phones.repairs.scan');
    Route::get('/handover', 'handover')->name('ra.phones.repairs.handover');
    Route::post('/handover/find', 'handoverFind')->middleware('throttle:600,1,ra-phones-scan')->name('ra.phones.repairs.find');
    Route::post('/handover', 'handoverSave')->middleware('throttle:60,1,ra-phones-sale')->name('ra.phones.repairs.save');
    Route::get('/report/{kind}', 'report')->whereIn('kind', ['handed', 'days', 'customers', 'people'])->name('ra.phones.repairs.report');
});

Route::middleware('auth')->prefix('pos/phones')->controller(App\Http\Controllers\RaPhoneDeskController::class)->group(function () {
    Route::get('/dashboard', 'home')->name('ra.phones.home');
    Route::get('/end-of-day', 'day')->name('ra.phones.day');
    Route::post('/end-of-day', 'dayClose')->middleware('throttle:20,1,ra-phones-day')->name('ra.phones.day.close');
    Route::post('/end-of-day/count', 'dayCount')->middleware('throttle:20,1,ra-phones-day')->name('ra.phones.day.count');
    Route::get('/prices', 'rates')->name('ra.phones.rates');
    Route::post('/prices', 'ratesSave')->middleware('throttle:120,1,ra-phones-edit')->name('ra.phones.rates.save');
    Route::get('/names', 'names')->name('ra.phones.names');
});

Route::middleware('auth')->prefix('pos/accounts')->controller(X::class)->group(function () {
    Route::get('/monthly', 'monthly')->name('ra.accounts.monthly');
    Route::post('/monthly', 'monthlySave')->middleware('throttle:60,1,ra-accounts')->name('ra.accounts.monthly.save');
    Route::post('/monthly/enter', 'monthlyPost')->middleware('throttle:30,1,ra-accounts')->name('ra.accounts.monthly.enter');
    Route::delete('/monthly/{id}', 'monthlyStop')->whereNumber('id')->middleware('throttle:30,1,ra-accounts')->name('ra.accounts.monthly.stop');
    Route::get('/visits', 'visits')->name('ra.accounts.visits');
    Route::get('/sent', 'sent')->name('ra.accounts.sent');
    Route::post('/sales/{id}/group', 'group')->whereNumber('id')->middleware('throttle:60,1,ra-invoice-wa')->name('ra.accounts.group');
});

Route::middleware('auth')->prefix('pos/accounts')->controller(App\Http\Controllers\RaPhoneMoneyController::class)->group(function () {
    Route::get('/ledger', 'ledger')->name('ra.accounts.ledger');
    Route::get('/money/{id}', 'receipt')->whereNumber('id')->name('ra.accounts.receipt');
    Route::get('/money/{id}/pdf', 'receiptPdf')->whereNumber('id')->name('ra.accounts.receipt.pdf');
    Route::post('/money/{id}/email', 'receiptEmail')->whereNumber('id')->middleware('throttle:30,1,ra-invoice-email')->name('ra.accounts.receipt.email');
    Route::post('/money/{id}/whatsapp', 'receiptWhatsapp')->whereNumber('id')->middleware('throttle:60,1,ra-invoice-wa')->name('ra.accounts.receipt.whatsapp');
});
// Signed link to one payment's receipt, sent by staff.
Route::get('/pos/money-link/{id}', [App\Http\Controllers\RaPhoneMoneyController::class, 'receiptLink'])->whereNumber('id')->middleware('throttle:60,1,ra-invoice-link')->name('ra.money-link');

Route::middleware('auth')->prefix('pos/accounts')->controller(A::class)->group(function () {
    Route::get('/', 'accounts')->name('ra.accounts');
    Route::get('/dashboard', 'dashboard')->name('ra.accounts.dashboard');
    Route::get('/profit', 'profit')->name('ra.accounts.profit');
    Route::get('/pay', 'pay')->name('ra.accounts.pay');
    Route::get('/new', 'create')->name('ra.accounts.new');
    Route::post('/new', 'store')->middleware('throttle:60,1,ra-accounts')->name('ra.accounts.store');
    Route::get('/import', 'import')->name('ra.accounts.import');
    Route::get('/import/example', 'example')->name('ra.accounts.import.example');
    Route::post('/import/check', 'importCheck')->middleware('throttle:30,1,ra-accounts-in')->name('ra.accounts.import.check');
    Route::post('/import', 'importSave')->middleware('throttle:30,1,ra-accounts-in')->name('ra.accounts.import.save');
    Route::get('/trial-balance', 'trial')->name('ra.accounts.trial');
    Route::get('/wording', 'wording')->name('ra.accounts.wording');
    Route::post('/wording', 'wordingSave')->middleware('throttle:30,1,ra-accounts')->name('ra.accounts.wording.save');
    Route::get('/sales', 'sales')->name('ra.accounts.sales');
    Route::get('/sales/{id}/pdf', 'pdf')->whereNumber('id')->name('ra.accounts.pdf');
    Route::get('/sales/{id}/excel', 'excel')->whereNumber('id')->name('ra.accounts.excel');
    Route::post('/sales/{id}/email', 'email')->whereNumber('id')->middleware('throttle:30,1,ra-invoice-email')->name('ra.accounts.email');
    Route::post('/sales/{id}/whatsapp', 'whatsapp')->whereNumber('id')->middleware('throttle:60,1,ra-invoice-wa')->name('ra.accounts.whatsapp');
    Route::get('/{id}', 'show')->whereNumber('id')->name('ra.accounts.show');
    Route::post('/{id}', 'update')->whereNumber('id')->middleware('throttle:60,1,ra-accounts')->name('ra.accounts.update');
    Route::post('/{id}/money', 'money')->whereNumber('id')->middleware('throttle:60,1,ra-accounts-money')->name('ra.accounts.money');
    Route::post('/{id}/use', 'useAdvance')->whereNumber('id')->middleware('throttle:60,1,ra-accounts-money')->name('ra.accounts.use');
    Route::post('/{id}/entry', 'entry')->whereNumber('id')->middleware('throttle:60,1,ra-accounts-money')->name('ra.accounts.entry');
    Route::post('/{id}/merge', 'merge')->whereNumber('id')->middleware('throttle:20,1,ra-accounts')->name('ra.accounts.merge');
    Route::delete('/money/{id}', 'moneyRemove')->whereNumber('id')->middleware('throttle:60,1,ra-accounts-money')->name('ra.accounts.money.delete');
    Route::delete('/entry/{id}', 'entryRemove')->whereNumber('id')->middleware('throttle:60,1,ra-accounts-money')->name('ra.accounts.entry.delete');
});
// Signed link to one return, sent by staff.
Route::get('/pos/return-link/{id}', [P::class, 'returnLink'])->whereNumber('id')->middleware('throttle:60,1,ra-invoice-link')->name('ra.return-link');
// Signed link to one invoice, sent to the customer by staff.
Route::get('/pos/invoice-link/{sale}', [A::class, 'link'])->whereNumber('sale')->middleware('throttle:60,1,ra-invoice-link')->name('ra.invoice-link');
