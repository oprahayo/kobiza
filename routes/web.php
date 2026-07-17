<?php

use App\Http\Controllers\Admin\CacAdminController;
use App\Http\Controllers\AttentionController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CacApplicationController;
use App\Http\Controllers\CacController;
use App\Http\Controllers\CacDocumentController;
use App\Http\Controllers\CacWebhookController;
use App\Http\Controllers\CashierShiftController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerOperationsController;
use App\Http\Controllers\CustomerStatementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\HospitalityController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceReminderController;
use App\Http\Controllers\MarketingAssetController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MarketingEventController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingCacController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\PosSyncController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\ProcurementReportController;
use App\Http\Controllers\ProductCodeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicCodeRedirectController;
use App\Http\Controllers\PublicCustomerStatementController;
use App\Http\Controllers\PublicDocumentController;
use App\Http\Controllers\PublicHospitalityController;
use App\Http\Controllers\PublicMarketingController;
use App\Http\Controllers\PublicStoreController;
use App\Http\Controllers\QuickCreateController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\StaffOperationsController;
use App\Http\Controllers\StockOperationsController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SupplierBillController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

Route::get('/s/{token}', [PublicStoreController::class, 'show'])->name('public.store.show');
Route::get('/s/{token}/pages/{slug}', [PublicStoreController::class, 'page'])->name('public.store.pages.show');
Route::get('/s/{token}/cart', [PublicStoreController::class, 'cart'])->name('public.store.cart');
Route::patch('/s/{token}/cart', [PublicStoreController::class, 'updateCart'])->middleware('throttle:60,1')->name('public.store.cart.update');
Route::delete('/s/{token}/cart', [PublicStoreController::class, 'removeCart'])->middleware('throttle:60,1')->name('public.store.cart.remove');
Route::get('/s/{token}/checkout', [PublicStoreController::class, 'checkoutPage'])->middleware('throttle:60,1')->name('public.store.checkout.show');
Route::post('/s/{token}/checkout', [PublicStoreController::class, 'checkout'])->middleware('throttle:10,1')->name('public.store.checkout');
Route::get('/p/{token}', [PublicStoreController::class, 'product'])->name('public.products.show');
Route::get('/q/p/{token}', [PublicStoreController::class, 'scan'])->name('public.products.scan');
Route::get('/q/s/{token}', [PublicStoreController::class, 'storeScan'])->name('public.store.scan');
Route::get('/q/i/{token}', [PublicCodeRedirectController::class, 'invoice'])->name('public.invoices.scan');
Route::get('/q/r/{token}', [PublicCodeRedirectController::class, 'receipt'])->name('public.receipts.scan');
Route::get('/q/v/{token}', [PublicHospitalityController::class, 'scan'])->name('public.hospitality.scan');
Route::post('/p/{token}/cart', [PublicStoreController::class, 'add'])->middleware('throttle:60,1')->name('public.products.cart');
Route::get('/order/{token}/confirmation', [PublicStoreController::class, 'confirmation'])->name('public.orders.confirmation');
Route::get('/track', [PublicStoreController::class, 'tracking'])->name('public.orders.track');
Route::post('/track', [PublicStoreController::class, 'findTracking'])->middleware('throttle:10,1')->name('public.orders.track.find');
Route::get('/track/{token}', [PublicStoreController::class, 'showTracking'])->middleware('throttle:30,1')->name('public.orders.track.show');
Route::post('/track/{token}/request', [PublicHospitalityController::class, 'request'])->middleware('throttle:6,1')->name('public.hospitality.request');
Route::get('/pay/{token}', [PublicDocumentController::class, 'invoice'])->name('public.invoices.show');
Route::get('/pay/{token}/pdf', [PublicDocumentController::class, 'invoicePdf'])->name('public.invoices.pdf');
Route::post('/pay/{token}/paystack', [PublicDocumentController::class, 'pay'])->name('public.invoices.paystack');
Route::get('/verify/receipt/{token}', [PublicDocumentController::class, 'receipt'])->name('public.receipts.show');
Route::get('/verify/receipt/{token}/pdf', [PublicDocumentController::class, 'receiptPdf'])->name('public.receipts.pdf');
Route::get('/statement/{token}', [PublicCustomerStatementController::class, 'show'])->middleware('throttle:30,1')->name('public.statements.show');
Route::get('/statement/{token}/pdf', [PublicCustomerStatementController::class, 'pdf'])->middleware('throttle:10,1')->name('public.statements.pdf');
Route::get('/purchase-order/{order}', [ProcurementController::class, 'publicPdf'])->middleware('throttle:30,1')->name('public.purchase-orders.pdf');
Route::get('/m/c/{delivery}', [PublicMarketingController::class, 'click'])->middleware('throttle:60,1')->name('public.campaign.click');
Route::post('/m/c/{delivery}/opt-out', [PublicMarketingController::class, 'optOut'])->middleware('throttle:10,1')->name('public.campaign.opt-out');
Route::get('/r/{code}', [PublicMarketingController::class, 'referral'])->middleware('throttle:60,1')->name('public.referrals.open');
Route::get('/loyalty/{account}', [PublicMarketingController::class, 'loyalty'])->middleware('throttle:30,1')->name('public.loyalty.show');
Route::post('/p/{product}/alerts', [PublicMarketingController::class, 'alert'])->middleware('throttle:8,1')->name('public.products.alerts.store');
Route::get('/review/{order}', [ReviewController::class, 'create'])->middleware('throttle:30,1')->name('public.reviews.create');
Route::post('/review/{order}', [ReviewController::class, 'store'])->middleware('throttle:5,1')->name('public.reviews.store');
Route::get('/events/{event}', [MarketingEventController::class, 'publicShow'])->name('public.events.show');
Route::post('/events/{event}/reserve', [MarketingEventController::class, 'reserve'])->middleware('throttle:8,1')->name('public.events.reserve');
Route::get('/event-reservations/{reservation}', [MarketingEventController::class, 'reservation'])->middleware('throttle:30,1')->name('public.events.reservations.show');
Route::post('/event-reservations/{reservation}/cancel', [MarketingEventController::class, 'cancelReservation'])->middleware('throttle:5,1')->name('public.events.reservations.cancel');
Route::get('/event-tickets/{ticket}', [MarketingEventController::class, 'ticket'])->middleware('throttle:30,1')->name('public.events.tickets.show');
Route::get('/event-tickets/{ticket}/qr.svg', [MarketingEventController::class, 'ticketQr'])->middleware('throttle:30,1')->name('public.events.tickets.qr');
Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');
Route::post('/api/webhooks/cac/application-status', CacWebhookController::class)->middleware('throttle:120,1')->name('webhooks.cac.application-status');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding/cac/decision', [OnboardingCacController::class, 'decision'])->name('onboarding.cac.decision');
    Route::post('/onboarding/cac/lookup', [OnboardingCacController::class, 'lookup'])->middleware('throttle:10,1')->name('onboarding.cac.lookup');
    Route::post('/onboarding/cac/lookup/{reference}/confirm', [OnboardingCacController::class, 'confirm'])->middleware('throttle:10,1')->name('onboarding.cac.confirm');
    Route::post('/onboarding/business', [OnboardingController::class, 'business'])->name('onboarding.business');
    Route::post('/onboarding/location', [OnboardingController::class, 'location'])->name('onboarding.location');
    Route::post('/onboarding/operations', [OnboardingController::class, 'operations'])->name('onboarding.operations');
    Route::post('/onboarding/store', [OnboardingController::class, 'store'])->name('onboarding.store');

    Route::post('/businesses/{business}/switch', [BusinessController::class, 'switch'])
        ->name('businesses.switch');
});

Route::middleware(['auth', 'verified', 'business'])->group(function () {
    Route::post('/api/scans/resolve', [ScanController::class, 'resolve'])->name('api.scans.resolve');
    Route::get('/api/scans/cache', [ScanController::class, 'cache'])->name('api.scans.cache');
    Route::get('/api/search', GlobalSearchController::class)->middleware('throttle:60,1')->name('api.search');
    Route::get('/api/notifications', [NotificationController::class, 'feed'])->name('api.notifications');

    Route::get('/dashboard', DashboardController::class)
        ->middleware('permission:view_dashboard')
        ->name('dashboard');
    Route::get('/attention', AttentionController::class)->middleware('permission:view_dashboard')->name('attention.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::middleware('permission:manage_products')->group(function () {
        Route::get('/scan/products', [ScanController::class, 'workspace'])->defaults('mode', 'products')->name('scan.products');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/import', [ProductImportController::class, 'index'])->name('products.import');
        Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::get('/products/{product}/codes/barcode.svg', [ProductCodeController::class, 'barcode'])->name('products.codes.barcode');
        Route::get('/products/{product}/variations/{variant}/codes/barcode.svg', [ProductCodeController::class, 'variantBarcode'])->name('products.variants.codes.barcode');
        Route::get('/products/{product}/variations/{variant}/codes/labels', [ProductCodeController::class, 'variantLabels'])->name('products.variants.codes.labels');
        Route::get('/products/{product}/codes/qr.svg', [ProductCodeController::class, 'qr'])->name('products.codes.qr');
        Route::get('/products/{product}/codes/labels', [ProductCodeController::class, 'labels'])->name('products.codes.labels');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::post('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'archive'])->name('products.archive');
        Route::post('/products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
        Route::patch('/products/{product}/visibility', [ProductController::class, 'visibility'])->name('products.visibility');
        Route::delete('/products/{product}/images/{image}', [ProductController::class, 'destroyImage'])->name('products.images.destroy');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::post('/categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::post('/quick/categories', [QuickCreateController::class, 'category'])->name('quick.categories.store');
        Route::post('/quick/products', [QuickCreateController::class, 'product'])->name('quick.products.store');

        Route::get('/codes', [ProductCodeController::class, 'centre'])->name('codes.index');
        Route::get('/codes/store/qr.svg', [ProductCodeController::class, 'storeQr'])->name('codes.store.qr');
        Route::get('/codes/store/templates/{template}', [ProductCodeController::class, 'storeTemplate'])->name('codes.store.template');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/history', [InventoryController::class, 'history'])->name('inventory.history');
    });

    Route::middleware('permission:manage_settings')->group(function () {
        Route::get('/store', [StoreController::class, 'edit'])->name('store.edit');
        Route::post('/store', [StoreController::class, 'update'])->name('store.update');
        Route::post('/store/shipping', [StoreController::class, 'storeShippingRate'])->name('store.shipping.store');
        Route::delete('/store/shipping/{rate}', [StoreController::class, 'destroyShippingRate'])->name('store.shipping.destroy');
        Route::patch('/hospitality/profile', [HospitalityController::class, 'updateProfile'])->name('hospitality.profile.update');
        Route::post('/hospitality/areas', [HospitalityController::class, 'storeArea'])->name('hospitality.areas.store');
        Route::post('/hospitality/service-points/bulk', [HospitalityController::class, 'bulkPoints'])->name('hospitality.points.bulk');
        Route::post('/hospitality/service-points/assign', [HospitalityController::class, 'assign'])->name('hospitality.points.assign');
        Route::patch('/hospitality/service-points/{point}', [HospitalityController::class, 'updatePoint'])->name('hospitality.points.update');
        Route::get('/hospitality/service-points/{point}/qr.svg', [HospitalityController::class, 'pointQr'])->name('hospitality.points.qr');
        Route::get('/hospitality/service-points/print', [HospitalityController::class, 'printPoints'])->name('hospitality.points.print');
        Route::post('/hospitality/stations', [HospitalityController::class, 'storeStation'])->name('hospitality.stations.store');
        Route::post('/hospitality/stations/assign', [HospitalityController::class, 'assignStation'])->name('hospitality.stations.assign');
    });

    Route::middleware('permission:adjust_inventory')->group(function () {
        Route::get('/scan/inventory', [ScanController::class, 'workspace'])->defaults('mode', 'inventory')->name('scan.inventory');
        Route::get('/inventory/adjust', [InventoryController::class, 'createAdjustment'])->name('inventory.adjust');
        Route::post('/inventory/adjust', [InventoryController::class, 'storeAdjustment'])->name('inventory.adjust.store');
        Route::get('/inventory/alerts', [StockOperationsController::class, 'index'])->name('inventory.alerts');
        Route::patch('/inventory/balances/{balance}/target', [StockOperationsController::class, 'target'])->name('inventory.targets.update');
        Route::post('/inventory/purchases', [StockOperationsController::class, 'purchase'])->name('inventory.purchases.store');
    });

    Route::middleware('permission:manage_customers')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::post('/customers/{customer}/notes', [CustomerController::class, 'addNote'])->name('customers.notes.store');
        Route::post('/customers/{customer}/labels', [CustomerOperationsController::class, 'syncLabels'])->name('customers.labels.sync');
        Route::post('/customer-groups', [CustomerOperationsController::class, 'storeGroup'])->name('customer-groups.store');
        Route::post('/customer-tags', [CustomerOperationsController::class, 'storeTag'])->name('customer-tags.store');
        Route::delete('/customers/{customer}', [CustomerController::class, 'archive'])->name('customers.archive');
    });

    Route::middleware('permission:view_customer_statements')->group(function () {
        Route::get('/customers/{customer}/statement', [CustomerStatementController::class, 'show'])->name('customers.statements.show');
        Route::get('/customers/{customer}/statement/pdf', [CustomerStatementController::class, 'pdf'])->name('customers.statements.pdf');
        Route::post('/customers/{customer}/statement/link', [CustomerStatementController::class, 'createLink'])->name('customers.statements.link');
        Route::post('/customers/{customer}/statement/email', [CustomerStatementController::class, 'email'])->name('customers.statements.email');
        Route::post('/customers/{customer}/statement/whatsapp', [CustomerStatementController::class, 'whatsapp'])->name('customers.statements.whatsapp');
    });

    Route::post('/customers/{customer}/credit', [CustomerOperationsController::class, 'applyCredit'])->middleware('permission:manage_customer_credit')->name('customers.credit.store');

    Route::middleware('permission:create_orders')->group(function () {
        Route::get('/hospitality', [HospitalityController::class, 'index'])->name('hospitality.index');
        Route::get('/pos', [OrderController::class, 'pos'])->middleware('permission:use_pos')->name('pos.index');
        Route::post('/api/pos/orders/sync', PosSyncController::class)->middleware('permission:use_pos')->name('api.pos.orders.sync');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::patch('/orders/{order}/status', [OrderController::class, 'status'])->name('orders.status');
        Route::patch('/orders/{order}/fulfilment', [OrderController::class, 'fulfilment'])->name('orders.fulfilment');
        Route::patch('/hospitality/orders/{order}/status', [HospitalityController::class, 'orderStatus'])->name('hospitality.orders.status');
        Route::patch('/hospitality/sessions/{session}/close', [HospitalityController::class, 'closeSession'])->name('hospitality.sessions.close');
        Route::get('/hospitality/alerts', [HospitalityController::class, 'alerts'])->name('hospitality.alerts');
    });

    Route::middleware('permission:create_invoices')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('/orders/{order}/invoice', [InvoiceController::class, 'fromOrder'])->name('orders.invoice');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'email'])->name('invoices.email');
        Route::post('/invoices/{invoice}/whatsapp', [InvoiceController::class, 'whatsapp'])->name('invoices.whatsapp');
        Route::get('/codes/invoices/{invoice}/qr.svg', [ProductCodeController::class, 'invoiceQr'])->name('codes.invoices.qr');
        Route::post('/quick/customers', [QuickCreateController::class, 'customer'])->name('quick.customers.store');
    });

    Route::middleware('permission:manage_reminders')->group(function () {
        Route::post('/invoices/{invoice}/reminders', [InvoiceReminderController::class, 'store'])->name('invoices.reminders.store');
        Route::patch('/invoices/{invoice}/reminders/{schedule}', [InvoiceReminderController::class, 'toggle'])->name('invoices.reminders.toggle');
        Route::post('/invoices/{invoice}/reminders/send', [InvoiceReminderController::class, 'send'])->name('invoices.reminders.send');
    });

    Route::middleware('permission:record_payments')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/hospitality/sessions/{session}/payments', [HospitalityController::class, 'recordSessionPayment'])->name('hospitality.sessions.payments.store');
        Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('invoices.payments.store');
        Route::patch('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('payments.confirm');
        Route::patch('/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
        Route::get('/payments/{payment}/proof', [PaymentController::class, 'proof'])->name('payments.proof');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/pdf', [ReceiptController::class, 'pdf'])->name('receipts.pdf');
        Route::post('/receipts/{receipt}/email', [ReceiptController::class, 'email'])->name('receipts.email');
        Route::post('/receipts/{receipt}/whatsapp', [ReceiptController::class, 'whatsapp'])->name('receipts.whatsapp');
        Route::get('/codes/receipts/{receipt}/qr.svg', [ProductCodeController::class, 'receiptQr'])->name('codes.receipts.qr');
    });

    Route::delete('/orders/{order}', [OrderController::class, 'cancel'])
        ->middleware('permission:cancel_orders')
        ->name('orders.cancel');

    Route::get('/finance', [FinanceController::class, 'index'])->middleware('permission:view_finance')->name('finance.index');
    Route::get('/finance/expenses', [FinanceController::class, 'expenses'])->middleware('permission:view_expenses')->name('finance.expenses.index');
    Route::middleware('permission:manage_expenses')->group(function () {
        Route::post('/finance/expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
        Route::post('/finance/expense-categories', [FinanceController::class, 'storeCategory'])->name('finance.expense-categories.store');
        Route::delete('/finance/expenses/{expense}', [FinanceController::class, 'destroyExpense'])->name('finance.expenses.destroy');
    });
    Route::get('/finance/expenses/{expense}/receipt', [FinanceController::class, 'receipt'])->middleware('permission:view_expenses')->name('finance.expenses.receipt');
    Route::middleware('permission:manage_shifts')->group(function () {
        Route::get('/finance/shifts', [CashierShiftController::class, 'index'])->name('finance.shifts.index');
        Route::post('/finance/shifts', [CashierShiftController::class, 'open'])->name('finance.shifts.open');
        Route::patch('/finance/shifts/{shift}/close', [CashierShiftController::class, 'close'])->name('finance.shifts.close');
        Route::patch('/finance/shifts/{shift}/approve', [CashierShiftController::class, 'approve'])->name('finance.shifts.approve');
    });
    Route::middleware('permission:view_reports')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/{format}', [ReportController::class, 'export'])->name('reports.export');
    });
    Route::get('/staff', [StaffOperationsController::class, 'index'])->middleware('permission:view_staff_reports')->name('staff.index');

    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/', [ProcurementController::class, 'dashboard'])->middleware('permission:manage_suppliers')->name('index');

        Route::middleware('permission:manage_suppliers')->group(function () {
            Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
            Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
            Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
            Route::post('/suppliers/{supplier}/notes', [SupplierController::class, 'note'])->name('suppliers.notes.store');
            Route::post('/suppliers/{supplier}/documents', [SupplierController::class, 'document'])->name('suppliers.documents.store');
            Route::get('/supplier-documents/{document}', [SupplierController::class, 'download'])->name('suppliers.documents.download');
            Route::get('/suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->name('suppliers.statement');
        });

        Route::middleware('permission:create_purchase_orders')->group(function () {
            Route::get('/purchase-orders', [ProcurementController::class, 'orders'])->name('purchase-orders.index');
            Route::get('/purchase-orders/create', [ProcurementController::class, 'createOrder'])->name('purchase-orders.create');
            Route::post('/purchase-orders', [ProcurementController::class, 'storeOrder'])->name('purchase-orders.store');
            Route::get('/purchase-orders/{order}', [ProcurementController::class, 'showOrder'])->name('purchase-orders.show');
            Route::get('/purchase-orders/{order}/pdf', [ProcurementController::class, 'pdf'])->name('purchase-orders.pdf');
            Route::post('/purchase-orders/{order}/email', [ProcurementController::class, 'email'])->name('purchase-orders.email');
            Route::post('/purchase-orders/{order}/cancel', [ProcurementController::class, 'cancel'])->name('purchase-orders.cancel');
        });
        Route::middleware('permission:approve_purchase_orders')->group(function () {
            Route::post('/purchase-orders/{order}/approve', [ProcurementController::class, 'approve'])->name('purchase-orders.approve');
            Route::post('/purchase-orders/{order}/reject', [ProcurementController::class, 'reject'])->name('purchase-orders.reject');
            Route::post('/approval-rules', [ProcurementController::class, 'rule'])->name('approval-rules.store');
        });
        Route::middleware('permission:receive_stock')->group(function () {
            Route::get('/receive', [ProcurementController::class, 'receivePage'])->name('receive.create');
            Route::post('/receive', [ProcurementController::class, 'receive'])->name('receive.store');
            Route::get('/receipts/{receipt}', [ProcurementController::class, 'receipt'])->name('receipts.show');
            Route::get('/quick-restock', [ProcurementController::class, 'quickRestockPage'])->name('quick-restock.create');
            Route::post('/quick-restock', [ProcurementController::class, 'quickRestock'])->name('quick-restock.store');
        });
        Route::middleware('permission:manage_supplier_bills')->group(function () {
            Route::get('/bills', [SupplierBillController::class, 'index'])->name('bills.index');
            Route::post('/bills', [SupplierBillController::class, 'store'])->name('bills.store');
            Route::get('/bills/{bill}', [SupplierBillController::class, 'show'])->name('bills.show');
            Route::get('/bills/{bill}/attachment', [SupplierBillController::class, 'attachment'])->name('bills.attachment');
            Route::post('/bills/{bill}/dispute', [SupplierBillController::class, 'dispute'])->name('bills.dispute');
        });
        Route::middleware('permission:pay_suppliers')->group(function () {
            Route::post('/bills/{bill}/pay', [SupplierBillController::class, 'pay'])->name('bills.pay');
            Route::post('/payments', [SupplierBillController::class, 'payMultiple'])->name('payments.store');
        });
        Route::middleware('permission:return_supplier_stock')->group(function () {
            Route::get('/returns/create', [ProcurementController::class, 'returnPage'])->name('returns.create');
            Route::post('/returns', [ProcurementController::class, 'returnStore'])->name('returns.store');
        });
        Route::middleware('permission:view_procurement_reports')->group(function () {
            Route::get('/reports', [ProcurementReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/export/{format}', [ProcurementReportController::class, 'export'])->name('reports.export');
        });
    });

    Route::prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', [MarketingController::class, 'index'])->middleware('permission:view_marketing_reports')->name('index');
        Route::get('/reports/export/{format}', [MarketingController::class, 'exportReport'])->middleware('permission:view_marketing_reports')->name('reports.export');
        Route::get('/customers/export', [MarketingController::class, 'exportCustomers'])->middleware('permission:export_customers')->name('customers.export');
        Route::middleware('permission:manage_promotions')->group(function () {
            Route::post('/promotions', [MarketingController::class, 'storePromotion'])->name('promotions.store');
            Route::patch('/promotions/{promotion}', [MarketingController::class, 'promotionAction'])->name('promotions.action');
        });
        Route::middleware('permission:manage_coupons')->group(function () {
            Route::post('/coupons', [MarketingController::class, 'storeCoupon'])->name('coupons.store');
            Route::patch('/coupons/{coupon}', [MarketingController::class, 'couponAction'])->name('coupons.action');
        });
        Route::middleware('permission:manage_campaigns')->group(function () {
            Route::post('/segments', [MarketingController::class, 'storeSegment'])->name('segments.store');
            Route::post('/segments/{segment}/refresh', [MarketingController::class, 'refreshSegment'])->name('segments.refresh');
            Route::post('/campaigns', [MarketingController::class, 'storeCampaign'])->name('campaigns.store');
            Route::post('/campaigns/{campaign}/approve', [MarketingController::class, 'approveCampaign'])->name('campaigns.approve');
            Route::post('/campaigns/{campaign}/send', [MarketingController::class, 'sendCampaign'])->name('campaigns.send');
            Route::post('/campaigns/{campaign}/test', [MarketingController::class, 'testCampaign'])->name('campaigns.test');
            Route::post('/abandoned-carts/identify', [MarketingController::class, 'identifyAbandoned'])->name('abandoned.identify');
            Route::post('/abandoned-carts/{recovery}/close', [MarketingController::class, 'closeAbandoned'])->name('abandoned.close');
            Route::post('/assets', [MarketingAssetController::class, 'store'])->name('assets.store');
            Route::get('/assets/{asset}', [MarketingAssetController::class, 'show'])->name('assets.show');
        });
        Route::middleware('permission:manage_loyalty')->group(function () {
            Route::post('/loyalty', [MarketingController::class, 'storeLoyalty'])->name('loyalty.store');
            Route::post('/loyalty/{program}/rewards', [MarketingController::class, 'storeReward'])->name('loyalty.rewards.store');
            Route::post('/loyalty/rewards/{reward}/redeem', [MarketingController::class, 'redeemReward'])->name('loyalty.rewards.redeem');
            Route::get('/loyalty/accounts/{account}/qr.svg', [MarketingController::class, 'loyaltyQr'])->name('loyalty.accounts.qr');
        });
        Route::middleware('permission:manage_referrals')->group(function () {
            Route::post('/referrals', [MarketingController::class, 'storeReferral'])->name('referrals.store');
            Route::post('/referrals/{program}/codes', [MarketingController::class, 'createReferralCode'])->name('referrals.codes.store');
            Route::get('/referrals/codes/{referral}/qr.svg', [MarketingController::class, 'referralQr'])->name('referrals.codes.qr');
        });
        Route::middleware('permission:manage_reviews')->group(function () {
            Route::get('/reviews/{review}/image', [ReviewController::class, 'image'])->name('reviews.image');
            Route::patch('/reviews/{review}/moderate', [ReviewController::class, 'moderate'])->name('reviews.moderate');
            Route::post('/reviews/{review}/reply', [ReviewController::class, 'reply'])->name('reviews.reply');
        });
        Route::middleware('permission:manage_events')->group(function () {
            Route::post('/events', [MarketingEventController::class, 'store'])->name('events.store');
            Route::get('/events/{event}', [MarketingEventController::class, 'show'])->name('events.show');
            Route::post('/events/{event}/ticket-types', [MarketingEventController::class, 'storeTicketType'])->name('events.ticket-types.store');
            Route::post('/events/{event}/check-in', [MarketingEventController::class, 'checkIn'])->name('events.check-in');
        });
    });

    Route::middleware('permission:use_cac_services')->prefix('cac')->name('cac.')->group(function () {
        Route::get('/', [CacController::class, 'index'])->name('index');
        Route::get('/help', [CacController::class, 'help'])->name('help');
        Route::get('/verifications', [CacController::class, 'verifications'])->name('verifications.index');
        Route::get('/verifications/{reference}', [CacController::class, 'showVerification'])->name('verifications.show');
        Route::get('/transactions', [CacController::class, 'transactions'])->name('transactions.index');
        Route::get('/documents', [CacController::class, 'documents'])->name('documents.index');

        Route::middleware('permission:verify_businesses')->group(function () {
            Route::get('/verify', [CacController::class, 'verify'])->name('verify');
            Route::post('/verify', [CacController::class, 'storeVerification'])->middleware('throttle:20,1')->name('verify.store');
            Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        });

        Route::middleware('permission:register_business_names')->group(function () {
            Route::get('/applications', [CacApplicationController::class, 'index'])->name('applications.index');
            Route::post('/applications', [CacApplicationController::class, 'create'])->name('applications.create');
            Route::get('/applications/{reference}', [CacApplicationController::class, 'show'])->name('applications.show');
            Route::patch('/applications/{reference}/section', [CacApplicationController::class, 'section'])->name('applications.section');
            Route::post('/applications/{reference}/compliance', [CacApplicationController::class, 'compliance'])->middleware('throttle:10,1')->name('applications.compliance');
            Route::post('/applications/{reference}/payment', [CacApplicationController::class, 'payment'])->name('applications.payment');
            Route::post('/applications/{reference}/submit', [CacApplicationController::class, 'submit'])->middleware('throttle:5,1')->name('applications.submit');
            Route::post('/applications/{reference}/correct', [CacApplicationController::class, 'correct'])->middleware('throttle:5,1')->name('applications.correct');
        });

        Route::middleware('permission:manage_cac_documents')->group(function () {
            Route::post('/applications/{reference}/documents', [CacDocumentController::class, 'store'])->name('documents.store');
            Route::post('/applications/{reference}/signature', [CacDocumentController::class, 'signature'])->name('documents.signature');
            Route::post('/applications/{reference}/documents/reuse', [CacDocumentController::class, 'reuse'])->name('documents.reuse');
            Route::post('/applications/{reference}/documents/{document}/replace', [CacDocumentController::class, 'replace'])->name('documents.replace');
            Route::get('/documents/{document}/download', [CacDocumentController::class, 'download'])->middleware('throttle:30,1')->name('documents.download');
        });
    });
});

Route::middleware(['auth', 'verified', 'platform_admin'])->prefix('admin/cac')->name('admin.cac.')->group(function () {
    Route::get('/', [CacAdminController::class, 'index'])->name('index');
    Route::patch('/services/{service}', [CacAdminController::class, 'service'])->name('services.update');
    Route::patch('/provider', [CacAdminController::class, 'provider'])->name('provider.update');
    Route::post('/reconcile/{reference?}', [CacAdminController::class, 'reconcile'])->name('reconcile');
    Route::post('/events/{event}/retry', [CacAdminController::class, 'retryEvent'])->name('events.retry');
    Route::post('/transactions/{transaction}/refund', [CacAdminController::class, 'refund'])->name('transactions.refund');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
