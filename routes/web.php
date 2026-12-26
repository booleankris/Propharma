<?php

use App\Exports\Orders\InvoiceExport;
use App\Http\Controllers\Admin\ArticlesController;
use App\Http\Controllers\Admin\MatchController;
use App\Http\Controllers\Admin\MatchDayController;
use App\Http\Controllers\Admin\PermissionsController;
use App\Http\Controllers\Admin\PharmacyController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\ScanningController;
use App\Http\Controllers\Admin\SlidersController;
use App\Http\Controllers\Admin\SquadMembersController;
use App\Http\Controllers\Admin\SquadOffcicialController;
use App\Http\Controllers\Admin\TeamsController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TicketingController;
use App\Http\Controllers\Admin\TicketingTransactionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VideosController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Master\CategoriesController;
use App\Http\Controllers\Master\CompositionsController;
use App\Http\Controllers\Master\CreditorsController;
use App\Http\Controllers\Master\DebtorsController;
use App\Http\Controllers\Master\DoctorsController;
use App\Http\Controllers\Master\DoctorServicesController;
use App\Http\Controllers\Master\FactoriesController;
use App\Http\Controllers\Master\ItemsController;
use App\Http\Controllers\Master\LocationsController;
use App\Http\Controllers\Master\MasterDataExportController;
use App\Http\Controllers\Master\MedicineController;
use App\Http\Controllers\Master\ParametersController;
use App\Http\Controllers\Master\PatientsController;
use App\Http\Controllers\Master\PatientMedicineCardController;
use App\Http\Controllers\Master\PatientTransactionsController;
use App\Http\Controllers\Master\ReportedMedicineController;
use App\Http\Controllers\Orders\OrdersController;
use App\Http\Controllers\Orders\ReceivingController;
use App\Http\Controllers\Sales\ReturDataController;
use App\Http\Controllers\Sales\SalesDataController;
use App\Http\Controllers\AdminItemController;
use App\Http\Controllers\CreditorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoicesController;
use App\Http\Controllers\LandingpageController;
use App\Http\Controllers\MedicineOrderHistoryController;
use App\Http\Controllers\OrdersPayment;
use App\Http\Controllers\OrdersTrackingController;
use App\Http\Controllers\ParetoController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RejectController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReturController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SquadController;
use App\Http\Controllers\StaffStatsController;
use App\Http\Controllers\StockRevisionController;
use App\Http\Controllers\SuppliesController;
use App\Http\Controllers\TransactionReportController;
use App\Http\Controllers\TransfersController;
use App\Models\Item;
use App\Models\TicketTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\Calculation\Statistical\Averages\Mean;

Route::get('/teamregistration', [LandingpageController::class, 'index'])->name('teamregistration');
Route::post('/teamregister', [LandingpageController::class, 'teamRegister'])->name('teamregister');
Route::get('/teamregistersuccess', [LandingpageController::class, 'teamRegisterSuccess'])->name('teamregister.success');
Route::get('/team/{name}/{code}', [LandingpageController::class, 'squadRegistration'])->name('squadregistration');
Route::post('addsquad/team/{name}/{code}', [SquadController::class, 'SquadOfficialStore'])->name('SquadOfficial.store');
Route::delete('/squad-official/{id}', [SquadController::class, 'SquadOfficialDestroy'])->name('SquadOfficial.destroy');

Route::get('/payment/{slug}/{code}', [LandingpageController::class, 'dpSquadRegister'])->name('dp.payment.squad');

Route::post('addsquadmember/team/{name}/{code}', [SquadController::class, 'SquadMemberStore'])->name('SquadMember.store');
Route::delete('/squad-member/{id}', [SquadController::class, 'SquadMemberDestroy'])->name('SquadMember.destroy');

Route::get('/download/{filename}', [SquadController::class, 'download'])->name('file.download');
Route::post('/upload/{name}/{code}', [SquadController::class, 'upload'])->name('file.upload');

Route::post('/recreate/payment', [SquadController::class, 'recreatePayment'])->name('payment.recreate');
Route::get('/matches', [LandingpageController::class, 'matches'])->name('matches');
Route::get('/ticket', [LandingpageController::class, 'tickets'])->name('ticket');
Route::get('/checkout/{id}', [LandingpageController::class, 'checkout'])->name('checkout');
Route::post('/buyticket/{id}', [LandingpageController::class, 'buyTicket'])->name('buyticket');
Route::get('/checkticket/{code}', [LandingpageController::class, 'checkTicket'])->name('check.ticket');

// Swagger API Documentation (OpenAPI 3.0)
Route::get('/api/docs', function () {
    return view('docs.swagger');
})->name('api.docs');
Route::get('/docs', function () {
    return view('docs.swagger');
});

// Redirect root to login
Route::get('/', function () {
    return redirect()->route('login');
});

// Auth routes (login only)
Auth::routes([
    'register' => false,
    'verify' => false,
]);

Route::get('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect()->route('login')->with('warning', 'Anda telah berhasil logout.');
})->name('logout.get');

Route::middleware(['auth', 'role:administrator|General Manager|manager|Manager'])->group(function () {
    Route::resource('users', UserController::class);
    Route::resource('roles', RolesController::class);
    Route::resource('pharmacies', PharmacyController::class);
});

Route::middleware(['auth', 'role:administrator'])->group(function () {
    // Admin Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::patch('permissions/sort-module', [PermissionsController::class, 'sortModule'])->name('permissions.sort-module');
    Route::resource('permissions', PermissionsController::class, [
        'except' => [
            'create',
            'show',
            'edit'
        ]
    ]);

    // Route::get('')
    Route::resource('teams.squadofficials', SquadOffcicialController::class);
    Route::resource('teams.squadmembers', SquadMembersController::class);
    Route::delete('teams/{id}', [TeamsController::class, 'delete'])->name('teams.delete');
    Route::get('teams/download/{id}', [TeamsController::class, 'download'])->name('teams.download');
    Route::get('downloadteam/', [TeamsController::class, 'downloadteam'])->name('allteam.download');
    Route::resource('adminitems', AdminItemController::class);
    Route::resource('teams', TeamsController::class);
    Route::resource('matchday', MatchDayController::class);
    Route::resource('matchday.matches', MatchController::class);
    Route::resource('tickets', TicketController::class);
    Route::get('downloadticket/', [ScanningController::class, 'downloadticket'])->name('tickets.download');
    Route::resource('scanning', ScanningController::class);
    Route::resource('report', TransactionReportController::class);
    Route::post('searchreport/', [TransactionReportController::class, 'searchreport'])->name('searchreport');
});

Route::middleware(['auth', 'role:HO|administrator|General Manager|Koordinator|koordinator'])->group(function () {
    Route::post('/pharmacy/switch', [\App\Http\Controllers\PharmacySelectorController::class, 'switch'])->name('pharmacy.switch');
});

Route::middleware(['auth', 'role:HO|administrator|General Manager'])->group(function () {
    Route::get('/ho/analytics', [\App\Http\Controllers\HO\HODashboardController::class, 'index'])->name('ho.analytics');
    Route::get('/ho/analytics/data', [\App\Http\Controllers\HO\HODashboardController::class, 'getData'])->name('ho.analytics.data');
    Route::get('/ho/analytics/export-stock', [\App\Http\Controllers\HO\HODashboardController::class, 'exportStock'])->name('ho.analytics.export-stock');
    Route::get('/ho/analytics/stock-table', [\App\Http\Controllers\HO\HODashboardController::class, 'getStockTable'])->name('ho.analytics.stock-table');
});

// Master Pelaporan Obat (General Manager & Koordinator)
Route::middleware(['auth', 'role:General Manager|Koordinator|koordinator|manager|Manager|administrator'])->prefix('reported-medicines')->name('reported-medicines.')->group(function () {
    Route::get('/', [ReportedMedicineController::class, 'index'])->name('index');
    Route::get('/search', [ReportedMedicineController::class, 'searchMedicines'])->name('search');
    Route::post('/', [ReportedMedicineController::class, 'store'])->name('store');
    Route::put('/{id}', [ReportedMedicineController::class, 'update'])->name('update');
    Route::delete('/{id}', [ReportedMedicineController::class, 'destroy'])->name('destroy');
    Route::get('/export', [ReportedMedicineController::class, 'export'])->name('export');
});
Route::get('/home', [HomeController::class, 'index'])
    ->middleware(['auth', 'role:General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance'])
    ->name('home');

Route::middleware(['auth', 'role:General Manager|manager|Manager|administrator'])->prefix('general-manager')->name('general-manager.')->group(function () {
    Route::get('/roles', [\App\Http\Controllers\GeneralManagerController::class, 'index'])->name('users.roles.index');

    // Manajemen User (termasuk Atur Role Users)
    Route::post('/users', [\App\Http\Controllers\GeneralManagerController::class, 'storeUser'])->name('users.store');
    Route::put('/users/{user}', [\App\Http\Controllers\GeneralManagerController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/roles', [\App\Http\Controllers\GeneralManagerController::class, 'updateRoles'])->name('users.roles');
    Route::delete('/users/{user}', [\App\Http\Controllers\GeneralManagerController::class, 'destroyUser'])->name('users.destroy');

    // Manajemen Role
    Route::post('/roles', [\App\Http\Controllers\GeneralManagerController::class, 'storeRole'])->name('roles.store');
    Route::put('/roles/{role}', [\App\Http\Controllers\GeneralManagerController::class, 'updateRole'])->name('roles.update');
    Route::delete('/roles/{role}', [\App\Http\Controllers\GeneralManagerController::class, 'destroyRole'])->name('roles.destroy');

    // Manajemen Apotek
    Route::post('/pharmacies', [\App\Http\Controllers\GeneralManagerController::class, 'storePharmacy'])->name('pharmacies.store');
    Route::put('/pharmacies/{pharmacy}', [\App\Http\Controllers\GeneralManagerController::class, 'updatePharmacy'])->name('pharmacies.update');
    Route::delete('/pharmacies/{pharmacy}', [\App\Http\Controllers\GeneralManagerController::class, 'destroyPharmacy'])->name('pharmacies.destroy');
});

Route::middleware(['auth', 'role:General Manager|Kasir|Gudang PMI|HO|administrator|manager|Manager|Koordinator|koordinator|Online|Online Grab|Online Shopee|Digital|UMKM|operator|Operator|Finance'])->group(function () {
    Route::get('/near-expiry', [HomeController::class, 'nearExpiry'])->name('kasir.nearExpiry');
    Route::get('/stock-notifications', [HomeController::class, 'stockNotifications'])->name('kasir.stockNotifications');
    Route::get('/stock-notifications/export', [HomeController::class, 'exportStockNotifications'])->name('kasir.stockNotifications.export');

    // Global Feature
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('profile/{edit?}', [HomeController::class, 'profile'])->name('profile');
        Route::put('profile/edit', [HomeController::class, 'updateProfile'])->name('profile-update');
    });

    Route::resource('sales', SalesController::class);

    // Initiate New Transaction
    Route::post('/createtransaction/', [SalesController::class, 'createTransaction'])->name('transaction.createnew');
    Route::post('/addtocart', [SalesController::class, 'addToCart'])
        ->name('transaction.addToCart');
    Route::post('removecart', [SalesController::class, 'removeItem'])->name('transaction.removeItem');

    Route::post('/transaction/heartbeat', [SalesController::class, 'heartbeat'])->name('transaction.heartbeat');

    // Jasa (transaksi tipe JASA). Route GET harus didefinisikan sebelum
    // '/transaction/{type}/{id?}' agar tidak tertangkap sebagai tipe transaksi.
    Route::get('/transaction/service/search', [SalesController::class, 'searchServices'])->name('transaction.service.search');
    Route::post('/transaction/service', [SalesController::class, 'saveService'])->name('transaction.service.save');
    Route::post('/transaction/service/invoice-type', [SalesController::class, 'updateServiceInvoiceType'])->name('transaction.service.invoiceType');
    Route::delete('/transaction/service', [SalesController::class, 'deleteService'])->name('transaction.service.delete');

    Route::get('/transaction/{type}/{id?}', [SalesController::class, 'index'])->name('transaction');
    Route::post('/transaction/checkout', [SalesController::class, 'checkout'])->name('transaction.checkout');
    Route::post('/transaction/mark-visitor', [SalesController::class, 'markVisitor'])->name('transaction.markVisitor');
    Route::post('/gettransaction/', [SalesController::class, 'getTransactionItem'])->name('transaction.getTransactionItem');
    Route::get('/getcart/cartItem/{id}', [SalesController::class, 'getCartItem']);
    Route::post('/getcart/update-cart', [SalesController::class, 'updateCart'])
        ->name('transaction.updateCart');

    // ------ Modal Data On Transaction (For Modal) -----

    // Medicine Data
    Route::get('/transactions/getmedicinemaster', [SalesController::class, 'openMedicineMaster'])->name('openMedicineMaster');

    // Transaction Data
    Route::get('/transactions/gettransactiondata', [SalesController::class, 'openTransactionData']);
    Route::get('/transactions/{id}/items', [SalesController::class, 'getTransactionItems'])->name('transactions.items');

    // Verify PIN
    Route::post('/verifypin', [SalesController::class, 'verifyPin'])->name('transactions.verifypin');

    // ------ Modal Data On Transaction (For Modal) -----

    Route::delete('/transaction/cartItem/{id}', [SalesController::class, 'deleteCartItem'])
        ->name('transaction.cartItem.delete');

    // Route::post('addtocart', [SalesController::class, 'addToCart'])->name('sales.addToCart');
    Route::post('moreitem', [SalesController::class, 'moreItem'])->name('sales.moreItem');
    Route::post('lessitem', [SalesController::class, 'lessItem'])->name('sales.lessItem');
    Route::post('removeitem/{id}', [SalesController::class, 'removeItem'])->name('sales.removeItem');
    Route::post('checkoutitem', [SalesController::class, 'checkoutItem'])->name('sales.checkout');
    Route::post('sendembalase', [SalesController::class, 'sendEmbalase'])->name('sales.sendembalase');
    Route::post('deleteTransaction', [SalesController::class, 'deleteTransaction'])->name('sales.deletetransaction');
    Route::get('/print/receipt/{id}', [PrintController::class, 'receipt'])->name('sales.print');
    Route::get('/print/fullreceipt/{id}', [PrintController::class, 'fullReceipt'])->name('salesrecipe.print');
    Route::get('/print/kwitansi/{id}', [PrintController::class, 'kwitansi'])->name('sales.kwitansi');
    Route::post('/print/kwitansi/{id}/claim', [PrintController::class, 'claimKwitansiPrint'])->name('sales.kwitansi.claim');
    Route::get('/kasir/print-smart-receipt/{id}', [PrintController::class, 'printSmartReceipt'])->name('transaction.printSmartReceipt');

    // ================================================================== Add Data =========================================================================
    Route::post('/addpatient', [SalesController::class, 'addPatient'])
        ->name('transaction.addPatient');
    Route::post('/adddoctor', [SalesController::class, 'addDoctor'])
        ->name('transaction.addDoctor');

    // ================================================================== Add Data =========================================================================

    // Export Master Data (Dapat diakses oleh semua role termasuk Koordinator & Kasir)
    Route::get('/master-data/{type}/export', MasterDataExportController::class)
        ->whereIn('type', array_keys(config('master_exports')))
        ->name('master-data.export');

    // Master Data (Role HO, Operator, Koordinator & General Manager)
    Route::middleware(['role:HO|operator|Operator|administrator|Koordinator|koordinator|General Manager'])->group(function () {
        Route::resource('creditors', CreditorsController::class)->except(['show']);
        Route::post('creditors/{id}/restore', [CreditorsController::class, 'restore'])->name('creditors.restore');
        Route::resource('debtors', DebtorsController::class)->except(['show']);
        Route::get('doctors/duplicates', [DoctorsController::class, 'getDuplicates'])->name('doctors.duplicates');
        Route::post('doctors/merge-duplicates', [DoctorsController::class, 'mergeDuplicates'])->name('doctors.mergeDuplicates');
        Route::patch('doctors/{doctor}/toggle-status', [DoctorsController::class, 'toggleStatus'])->name('doctors.toggle-status');
        Route::resource('doctors', DoctorsController::class)->except(['show']);

        // Master Jasa & Ongkir (jasa/tindakan dokter & ongkir)
        Route::resource('doctor-services', DoctorServicesController::class)->except(['show', 'create']);
        Route::resource('compositions', CompositionsController::class)->except(['show']);
        Route::resource('factories', FactoriesController::class)->except(['show']);
        Route::resource('categories', CategoriesController::class)->except(['show']);
        Route::prefix('medicines')->name('medicines.')->group(function () {
            Route::get('/', [MedicineController::class, 'index'])->name('index');
            Route::post('/', [MedicineController::class, 'store'])->name('store');
            Route::post('/import', [MedicineController::class, 'import'])->name('import');
            Route::post('/import/execute', [MedicineController::class, 'executeImport'])->name('import.execute');
            Route::put('/{id}', [MedicineController::class, 'update'])->name('update');
            Route::delete('/{id}', [MedicineController::class, 'destroy'])->name('destroy');
            Route::post('/{id}/restore', [MedicineController::class, 'restore'])->name('restore');
            Route::get('/{id}/edit-creditor', [MedicineController::class, 'editCreditor'])->name('editCreditor');
        });

        Route::resource('parameters', ParametersController::class)->except(['show']);
        Route::resource('items', ItemsController::class)->except(['show', 'store']);
        Route::resource('locations', LocationsController::class)->except(['show']);

        // Master Addition
        Route::get('/medicines/{id}/edit-data', [MedicineController::class, 'editCreditor']);
    });

    // Data Pasien & Kunjungan Pasien (Dapat diakses juga oleh Koordinator & General Manager)
    Route::middleware(['role:HO|operator|Operator|administrator|Koordinator|koordinator|General Manager'])->group(function () {
        Route::get('patients/duplicates', [PatientsController::class, 'getDuplicates'])->name('patients.duplicates');
        Route::get('patients/merge-search', [PatientsController::class, 'mergeSearch'])->name('patients.mergeSearch');
        Route::post('patients/merge-duplicates', [PatientsController::class, 'mergeDuplicates'])->name('patients.mergeDuplicates');
        Route::post('patients/bulk-status', [PatientsController::class, 'bulkStatus'])->name('patients.bulkStatus');
        Route::patch('patients/{patient}/toggle-status', [PatientsController::class, 'toggleStatus'])->name('patients.toggle-status');
        Route::resource('patients', PatientsController::class)->except(['show']);

        // Kunjungan / Transaksi Pasien
        Route::prefix('master/patient-transactions')->name('master.patient-transactions.')->group(function () {
            Route::get('/', [PatientTransactionsController::class, 'index'])->name('index');
            Route::get('/search-patients', [PatientTransactionsController::class, 'searchPatients'])->name('search-patients');
            Route::get('/preview', [PatientTransactionsController::class, 'preview'])->name('preview');
            Route::post('/export', [PatientTransactionsController::class, 'export'])->name('export');
            Route::get('/export-status/{id}', [PatientTransactionsController::class, 'exportStatus'])->name('export-status');
            Route::get('/export-download/{id}', [PatientTransactionsController::class, 'exportDownload'])->name('export-download');
        });

        // Kartu Obat Pasien (Riwayat Obat, Frekuensi & Retur)
        Route::prefix('master/patient-medicine-cards')->name('master.patient-medicine-cards.')->group(function () {
            Route::get('/', [PatientMedicineCardController::class, 'index'])->name('index');
            Route::get('/data', [PatientMedicineCardController::class, 'data'])->name('data');
            Route::get('/search-patients', [PatientMedicineCardController::class, 'searchPatients'])->name('search-patients');
            Route::get('/search-medicines', [PatientMedicineCardController::class, 'searchMedicines'])->name('search-medicines');
            Route::get('/export', [PatientMedicineCardController::class, 'export'])->name('export');
        });
    });

    // Sales Data
    Route::get('/data/sales', [SalesDataController::class, 'index'])->name('salesdata.index');
    Route::get('/data/sales/export', [SalesDataController::class, 'export'])->name('salesdata.export');
    Route::get('/data/pending', [SalesDataController::class, 'pending'])->name('salesdata.pending');
    Route::get('/sales/transaction/{id}/items', [SalesDataController::class, 'transactionItems']);
    Route::post('/data/sales/{id}/update-payment', [SalesDataController::class, 'updatePayment'])->name('salesdata.update-payment');
    Route::post('/data/sales/bulk-update-channel', [SalesDataController::class, 'bulkUpdateChannel'])->name('salesdata.bulk-update-channel');
    Route::post('/data/sales/{id}/update-channel', [SalesDataController::class, 'updateChannel'])->name('salesdata.update-channel');

    // Medicine Order History
    Route::get('/medicineorderhistory', [MedicineOrderHistoryController::class, 'index'])
        ->name('medicine-order-history.index');

    Route::get('/medicineorderhistory/data', [MedicineOrderHistoryController::class, 'data'])
        ->name('medicine-order-history.data');

    Route::get('/medicineorderhistory/searchmedicine', [MedicineOrderHistoryController::class, 'searchMedicine'])
        ->name('medicine-order-history.searchmedicine');

    // Sales Reject
    Route::get('/reject', [RejectController::class, 'reject'])->name('sales.reject');
    Route::get('/getreject', [RejectController::class, 'getReject'])->name('sales.getreject');
    Route::get('/reject/follow-up', [RejectController::class, 'followUpIndex'])->name('sales.reject.follow-up');
    Route::get('/reject/follow-up/export', [RejectController::class, 'exportFollowUp'])->name('sales.reject.follow-up.export');
    Route::put('/reject/{id}/follow-up', [RejectController::class, 'updateFollowUp'])->name('sales.reject.follow-up.update');
    Route::post('/reject/follow-up/options', [RejectController::class, 'storeFollowUpOption'])->name('sales.reject.follow-up.options.store');
    Route::delete('/reject/follow-up/options/{id}', [RejectController::class, 'deleteFollowUpOption'])->name('sales.reject.follow-up.options.delete');
    Route::get('/reject/export', [RejectController::class, 'exportReject'])->name('sales.reject.export');
    Route::get('/reject/export/status/{id}', [RejectController::class, 'exportStatus'])->name('sales.reject.export.status');
    Route::get('reject/searchmedicine', [RejectController::class, 'searchMedicine'])->name('sales.searchmedicine');
    Route::post('reject/additemreject', [RejectController::class, 'addItemReject'])->name('sales.addItemReject');
    Route::put('reject/updateitemreject/{id}', [RejectController::class, 'updateItemReject'])->name('sales.updateItemReject');
    Route::delete('reject/deleteitemreject/{id}', [RejectController::class, 'deleteItemReject'])->name('sales.deleteItemReject');
    Route::post('/postrejecttion', [RejectController::class, 'postRejection'])->name('sales.rejection');

    // Sales Retur
    Route::get('/retur', [ReturController::class, 'retur'])->name('returdata.retur');
    Route::post('/retur/verifypin', [ReturController::class, 'verifyReturPin'])->name('returdata.verifypin');
    Route::post('/returitem', [ReturController::class, 'returItem'])->name('returdata.returItem');
    Route::get('/salesdata/returdata', [ReturController::class, 'returdata'])->name('returdata.returdata');
    Route::get('/salesdata/getreturmedicine', [ReturController::class, 'getReturMedicines'])->name('returdata.medicines');
    Route::get('retur/batches', [ReturController::class, 'getBatchesByMedicine'])->name('returdata.batches');
    Route::get('/data/retur', [ReturDataController::class, 'index'])->name('returdata.index');
    Route::get('/data/retur/export', [ReturDataController::class, 'export'])->name('returdata.export');

    // Orders Retur
    Route::get('/returorder', [ReturController::class, 'returOrders'])->name('returdata.returorders');
    Route::post('/returorderitem', [ReturController::class, 'returOrderItems'])->name('returdata.returorderitems');
    Route::get('/salesdata/returorderdata', [ReturController::class, 'returOrderdata'])->name('returdata.returorderdata');
    Route::get('/salesdata/getreturordermedicine', [ReturController::class, 'getReturOrderMedicines'])->name('returdata.ordermedicines');
    Route::get('salesdata/getbatchesbyorderedmedicine', [ReturController::class, 'getBatchesByOrderedMedicine'])->name('returdata.getBatchesByOrderedMedicine');

    // Supplies
    Route::get('/supplies', [SuppliesController::class, 'supplies'])->name('supplies.index');
    Route::get('/getsupplies', [SuppliesController::class, 'getSupplies'])->name('supplies.getSupplies');
    Route::get('/supplies/search-medicine', [SuppliesController::class, 'searchMedicine'])->name('supplies.searchMedicine');
    // Stock Data
    Route::get('/stock-data', [SuppliesController::class, 'stockData'])->name('supplies.stockData');
    Route::get('/stock-data/get', [SuppliesController::class, 'getStockData'])->name('supplies.getStockData');
    Route::get('/stock-data/medicine-select', [SuppliesController::class, 'medicineSelect'])->name('supplies.medicineSelect');
    Route::get('/stock-data/export', [SuppliesController::class, 'exportStockData'])->name('supplies.exportStockData');
    Route::get('/stock-data/export/status/{id}', [SuppliesController::class, 'exportStockDataStatus'])->name('supplies.exportStockDataStatus');
    Route::get('/stock-data/export/download/{id}', [SuppliesController::class, 'exportStockDataDownload'])->name('supplies.exportStockDataDownload');
    Route::get('/stock-data/mutation-history/{medicineId}', [SuppliesController::class, 'stockDataMutationHistory'])->name('supplies.stockDataMutationHistory');

    // Stock Opname
    Route::get('/stockopname', [SuppliesController::class, 'stockOpname'])->name('supplies.stockOpname');
    Route::get('/stockopname/template', [SuppliesController::class, 'downloadStockOpnameTemplate'])->name('supplies.stockOpname.template');
    Route::post('/stockopname/analyze-import', [SuppliesController::class, 'analyzeStockOpnameImport'])->name('supplies.stockOpname.analyze');
    Route::post('/stockopname/execute-import', [SuppliesController::class, 'executeStockOpnameImport'])->name('supplies.stockOpname.execute');
    Route::get('/stockopname/import-status/{id}', [SuppliesController::class, 'stockOpnameImportStatus'])->name('supplies.stockOpname.status');
    Route::get('/getmedicines', [SuppliesController::class, 'getMedicines'])->name('supplies.medicines');
    Route::get('/medicineStockLog', [SuppliesController::class, 'medicineStockLog'])->name('supplies.medicineStockLog');
    Route::post('/saveopname', [SuppliesController::class, 'Opname'])->name('supplies.opname');
    Route::post('/stockopname/reset-medicine-batches', [SuppliesController::class, 'resetMedicineBatches'])->name('supplies.resetMedicineBatches');
    Route::get('/export-stock', [SuppliesController::class, 'printStockData'])->name('supplies.printstockdata');
    Route::get('/export-stockopname', [SuppliesController::class, 'printStockOpname'])->name('supplies.printstockopname');
    Route::get('supplies/batches', [SuppliesController::class, 'getBatchesByMedicine'])->name('supplies.batches');
    Route::get('/supplies/scanner', [SuppliesController::class, 'scannerPage'])->name('supplies.scanner');
    Route::get('/supplies/scan', [SuppliesController::class, 'scanBarcode'])->name('supplies.scan');

    // Stock Revision (Revisi Stok Terfokus -> Masuk Kartu Stok)
    Route::prefix('stock-revision')->name('supplies.revision.')->group(function () {
        Route::get('/', [StockRevisionController::class, 'index'])->name('index');
        Route::get('/search-medicine', [StockRevisionController::class, 'searchMedicines'])->name('searchMedicine');
        Route::get('/anomalies', [StockRevisionController::class, 'anomalies'])->name('anomalies');
        Route::get('/history', [StockRevisionController::class, 'history'])->name('history');
        Route::get('/medicine/{medicineId}', [StockRevisionController::class, 'inspectMedicine'])->name('inspect');
        Route::post('/', [StockRevisionController::class, 'store'])->name('store');
    });

    // Daftar Stok Minus & Rebalance Zero-Sum
    Route::prefix('stock-negative')->name('supplies.negative.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NegativeStockController::class, 'index'])->name('index');
        Route::post('/rebalance', [\App\Http\Controllers\NegativeStockController::class, 'rebalance'])->name('rebalance');
        Route::post('/rebalance-all', [\App\Http\Controllers\NegativeStockController::class, 'rebalanceAll'])->name('rebalanceAll');
    });

    // Stock Detail
    Route::get('/stock-detail', [SuppliesController::class, 'stockDetail'])->name('supplies.stockDetail');
    Route::get('/getstockdetail', [SuppliesController::class, 'getStockDetail'])->name('supplies.getStockDetail');

    // Stock Storage
    Route::get('/stock-storage', [SuppliesController::class, 'storageSupplies'])->name('supplies.storage');
    Route::get('/getstockstorage', [SuppliesController::class, 'getStorageSupplies'])->name('supplies.getStorageSupplies');
    Route::get('/getstockstorage-batches', [SuppliesController::class, 'getStorageBatches'])->name('supplies.getStorageBatches');
    Route::get('/export-storage-stock', [SuppliesController::class, 'printStorageStockData'])->name('supplies.printStorageStockData');

    // Transfers
    Route::get('/transfers/create', [TransfersController::class, 'transfersCreate'])->name('transfers.create');
    Route::get('/transfers/requests/create', [TransfersController::class, 'createTransferRequest'])->name('transfers.requests.create');
    Route::post('/transfers/requests', [TransfersController::class, 'storeTransferRequest'])->name('transfers.requests.store');
    Route::get('/transfers/requests/medicines', [TransfersController::class, 'searchRequestMedicines'])->name('transfers.requests.medicines');
    Route::post('/transfers/requests/{transfer}/approve', [TransfersController::class, 'approveTransferRequest'])->name('transfers.requests.approve');
    Route::post('/transfers/requests/{transfer}/deny', [TransfersController::class, 'denyTransferRequest'])->name('transfers.requests.deny');
    Route::post('/transfers/verify-pin', [TransfersController::class, 'verifyTransferPin'])->name('transfers.verifypin');
    Route::post('/transfer', [TransfersController::class, 'transfer'])->name('transfer');
    Route::get('/search/getbatches', [TransfersController::class, 'searchBatches'])->name('search.getbatches');
    Route::get('/etalases', [TransfersController::class, 'index'])->name('etalases.index');
    Route::post('/etalases', [TransfersController::class, 'store'])->name('etalases.store');
    Route::put('/etalases/{etalase}', [TransfersController::class, 'update'])->name('etalases.update');
    Route::delete('/etalases/{etalase}', [TransfersController::class, 'destroy'])->name('etalases.destroy');
    Route::post('/transfers/items/{item}/etalase', [TransfersController::class, 'updateItemEtalase'])->name('transfers.updateItemEtalase');
    Route::get('/transfer-locations', [TransfersController::class, 'locationIndex'])->name('transfer_locations.index');
    Route::post('/transfer-locations', [TransfersController::class, 'locationStore'])->name('transfer_locations.store');
    Route::put('/transfer-locations/{transferLocation}', [TransfersController::class, 'locationUpdate'])->name('transfer_locations.update');
    Route::delete('/transfer-locations/{transferLocation}', [TransfersController::class, 'locationDestroy'])->name('transfer_locations.destroy');
    Route::post('/transfers/items/{item}/location', [TransfersController::class, 'updateItemLocation'])->name('transfers.updateItemLocation');
    Route::get('/transfers/export', [TransfersController::class, 'exportTransfers'])->name('transfers.export');
    Route::get('/transfers/export/status/{id}', [TransfersController::class, 'exportStatus'])->name('transfers.export.status');
    Route::get('/transfers/incoming', [TransfersController::class, 'incomingTransfers'])->name('transfers.incoming');
    Route::post('/transfers/{transfer}/accept', [TransfersController::class, 'acceptTransfer'])->name('transfers.accept');
    Route::post('/transfers/{transfer}/deny', [TransfersController::class, 'denyTransfer'])->name('transfers.deny');
    Route::get('/transfers/{id}/print', [TransfersController::class, 'printReceipt'])
        ->name('transfers.print');
    Route::get('/transfers/{id}/items', [TransfersController::class, 'getTransferItems'])->name('transfers.items');
    Route::post('/transfers/{item}/accept-item', [TransfersController::class, 'acceptItem'])->name('transfers.acceptItem');
    Route::post('/transfers/{item}/deny-item', [TransfersController::class, 'denyItem'])->name('transfers.denyItem');
    // Reports
    Route::get('/reports/transactions', [ReportsController::class, 'transactions'])->name('reports.transactions');
    Route::get('/reports/medicines', [ReportsController::class, 'medicines'])->name('reports.medicines');
    Route::get('/reports/doctors', [ReportsController::class, 'doctors'])->name('reports.doctors');
    Route::get('/reports/patients', [ReportsController::class, 'patients'])->name('reports.patients');
    Route::post('/reports', [ReportsController::class, 'reports'])->name('reports');

    // Pareto
    Route::get('/pareto', [ParetoController::class, 'index'])->name('pareto.index');
    Route::get('/getpareto', [ParetoController::class, 'salesPareto'])->name('pareto.get');
    Route::get('/getparetoorders', [ParetoController::class, 'ordersPareto'])->name('pareto.orders.get');
    Route::get('/exportpareto', [ParetoController::class, 'export'])->name('pareto.export');
    Route::get('/exportpareto/status/{id}', [ParetoController::class, 'exportStatus'])->name('pareto.export.status');
    Route::get('/exportpareto/download/{id}', [ParetoController::class, 'download'])->name('pareto.export.download');

    // Patient Export
    Route::post('/reports/export/patients', [ReportsController::class, 'exportPatients'])
        ->name('reports.export.patients');

    // Check Export Status
    Route::get('/reports/export/status/{id}', [ReportsController::class, 'exportStatus'])
        ->name('reports.export.status');
    Route::get('/test-pdf', function () {
        return Pdf::loadHTML('
                <!DOCTYPE html>
                <html>
                <body>
                    <img src="' . public_path('img/logo-sahabat.png') . '" width="40">
                </body>
                </html>
            ')->stream('test.pdf');
    });
    // Transaction Export
    Route::post('/reports/export/transactions', [ReportsController::class, 'exportTransactions'])
        ->name('reports.export.transactions');

    Route::get('/reports/export/transactions/status/{id}', [ReportsController::class, 'transactionExportStatus'])
        ->name('reports.export.transactions.status');

    Route::get('/reports/export/transactions/download/{id}', [ReportsController::class, 'transactionExportDownload'])
        ->name('reports.export.transactions.download');

    // Medicine Export
    Route::post('/reports/export/medicines', [ReportsController::class, 'exportMedicines']);
    Route::get('/reports/export/medicines/status/{id}', [ReportsController::class, 'exportMedicinesStatus']);
    Route::get('/reports/export/medicines/download/{id}', [ReportsController::class, 'exportMedicinesDownload']);

    // Pusat Export Baru (SIPNAP, Retur Jual/Beli, Monitoring ED, Penolakan)
    Route::post('/reports/export/special-medicines', [ReportsController::class, 'exportSpecialMedicines'])
        ->middleware('role:General Manager|Koordinator|manager|Manager')
        ->name('reports.export.specialMedicines');
    Route::post('/reports/export/sales-retur', [ReportsController::class, 'exportSalesRetur'])->name('reports.export.salesRetur');
    Route::post('/reports/export/purchase-retur', [ReportsController::class, 'exportPurchaseRetur'])->name('reports.export.purchaseRetur');
    Route::post('/reports/export/expiry-dates', [ReportsController::class, 'exportExpiryDates'])->name('reports.export.expiryDates');
    Route::post('/reports/export/rejects', [ReportsController::class, 'exportRejects'])->name('reports.export.rejects');

    // Order
    Route::get('/createorder', [OrdersController::class, 'createOrder'])->name('orders.create');
    Route::get('/orders', [OrdersController::class, 'order'])->name('orders.order');
    Route::post('/orders/additemorder', [OrdersController::class, 'addItemOrder'])->name('orders.addItemOrder');
    Route::get('/orders/search', [OrdersController::class, 'searchMedicine'])->name('orders.searchmedicine');
    Route::get('/orders/items', [OrdersController::class, 'orderItems'])
        ->name('orders.orderitems');
    Route::get('/orders/check-updates', [OrdersController::class, 'checkOrderUpdates'])
        ->name('orders.checkUpdates');
    Route::post('/orders/updateitems', [OrdersController::class, 'updateOrderItem'])
        ->name('orders.updateOrderItem');
    Route::post('/orders/deleteitems', [OrdersController::class, 'deleteOrderItem'])
        ->name('orders.deleteOrderItem');
    Route::post('/orders/completeorder', [OrdersController::class, 'completeOrder'])
        ->name('orders.completeOrder');
    Route::get('/orders/{id}/creditors', [OrdersController::class, 'getCreditors']);
    Route::get('/orders/{order}/printspb', [OrdersController::class, 'printSPB'])
        ->name('orders.print');
    Route::get('/orders/{order}/printspb-dotmatrix', [OrdersController::class, 'printSPBDotMatrix'])
        ->name('orders.print.dotmatrix');
    Route::get('/orders/printorder/{id}', [OrdersController::class, 'printOrder'])->name('orders.printorder');
    Route::get('/orders/print-preview/{order_id}', [OrdersController::class, 'printPreview']);
    Route::delete('/orders/{id}', [OrdersController::class, 'destroy'])->name('orders.destroy');

    Route::put('ordercreditors/{id}/sync-creditors', [MedicineController::class, 'syncCreditors'])->name('syncCreditors');
    Route::get('/creditors/all', [MedicineController::class, 'getAll'])->name('creditors.all');
    // =================== Smart Order ===================
    Route::get('/orders/smart-medicines', [OrdersController::class, 'smartMedicines'])->name('orders.smartMedicines');
    Route::get('/orders/smart-medicines/export', [OrdersController::class, 'exportSmartMedicines'])->name('orders.smartMedicines.export');
    Route::get('/orders/smart-medicines/export-rekap', [OrdersController::class, 'exportSmartOrderRecap'])->name('orders.smartMedicines.exportRecap');
    Route::post('/orders/addItemsBulk', [OrdersController::class, 'addItemsBulk'])->name('orders.addItemsBulk');

    // Receiving
    Route::get('/receiving', [ReceivingController::class, 'index'])->name('receiving.index');
    Route::get('/receive/{id}', [ReceivingController::class, 'receive'])->name('receiving.receive');

    Route::get('/createreceiving', [ReceivingController::class, 'createReceiving'])->name('receiving.create');
    Route::get('/searchbpba', [ReceivingController::class, 'searchBPBA'])->name('receiving.searchbpba');
    Route::get('/receiving/getorderitems/items', [ReceivingController::class, 'getOrderItems'])->name('receiving.getorderitems');
    Route::get('/receiving/check-invoice-number', [ReceivingController::class, 'checkInvoiceNumber'])->name('receiving.checkInvoiceNumber');
    Route::post('/receiving/addreceivingitem', [ReceivingController::class, 'addReceivingItem'])->name('receiving.addreceivingitem');
    Route::get('/receiving/print/{id}', [ReceivingController::class, 'printReceiving']);
    Route::get('/receiving/print/{id}/faktur/{faktur_id}', [ReceivingController::class, 'printReceiving']);
    Route::get('/invoice/print/{id}', [ReceivingController::class, 'printInvoice']);
    Route::put('/receiving-items/{id}', [ReceivingController::class, 'updateReceivingItem'])->name('receiving.updateItem');
    Route::delete('/receiving-items/{id}', [ReceivingController::class, 'deleteReceivingItem'])->name('receiving.deleteItem');
    Route::delete('/receiving-draft-items/{id}', [ReceivingController::class, 'deleteReceivingDraftItem'])->name('receiving.deleteDraftItem');
    Route::get('/orders/{orderId}/revision', [ReceivingController::class, 'invoiceRevision'])->name('receiving.revision');
    Route::get('/orders/revision/search-master-medicine', [ReceivingController::class, 'searchMasterMedicine'])->name('receiving.revision.searchMasterMedicine');
    Route::post('/orders/{orderId}/revision/add-item', [ReceivingController::class, 'addRevisionItem'])->name('receiving.revision.addItem');
    Route::post('/orders/{orderId}/revision/merge-details', [ReceivingController::class, 'mergeRevisionDetails'])->name('receiving.revision.mergeDetails');
    Route::post('/orders/{orderId}/revision/move-item', [ReceivingController::class, 'moveRevisionItem'])->name('receiving.revision.moveItem');
    Route::post('/orders/{orderId}/revision/details/{detailsId}/invoice-number', [ReceivingController::class, 'updateRevisionInvoiceNumber'])->name('receiving.revision.updateInvoiceNumber');
    Route::delete('/orders/{orderId}/revision/details/{detailsId}', [ReceivingController::class, 'deleteEmptyRevisionDetails'])->name('receiving.revision.deleteDetails');
    Route::get('/orders/{orderId}/comparison', [ReceivingController::class, 'orderComparison'])->name('orders.comparison');
    Route::get('/receiving/rincian', [ReceivingController::class, 'rincianIndex'])->name('receiving.rincian');
    Route::get('/orders/{orderId}/rincian', [ReceivingController::class, 'orderRincian'])->name('orders.rincian');

    // Save Order
    Route::post('/receiving/completeorder', [ReceivingController::class, 'completeOrder'])
        ->name('receiving.completeOrder');

    // Resolve Order
    Route::post('/receiving/saveOrder', [ReceivingController::class, 'saveOrder'])
        ->name('receiving.saveOrder');

    Route::get('/receiving/orderlist', [ReceivingController::class, 'orderList'])->name('receiving.orderlist');
    Route::get('/searchreceivingdetails', [ReceivingController::class, 'searchReceivingDetails'])->name('receiving.searchreceivingdetails');
    Route::get('/searchselectcreditors', [ReceivingController::class, 'selectCreditors'])->name('receiving.selectCreditors');

    Route::get('/receiving/history', [ReceivingController::class, 'history'])->name('receiving.history');
    Route::get('/receiving/gethistory', [ReceivingController::class, 'gethistory'])->name('receiving.gethistory');
    Route::get('/receiving/history/export', [ReceivingController::class, 'exportHistory'])->name('receiving.history.export');
    Route::get('/receiving/buy-price-history', [ReceivingController::class, 'buyPriceHistory'])->name('receiving.buyPriceHistory');
    Route::get('/receiving/get-buy-price-history', [ReceivingController::class, 'getBuyPriceHistory'])->name('receiving.getBuyPriceHistory');
    Route::get('/receiving/export-buy-price-history', [ReceivingController::class, 'exportBuyPriceHistory'])->name('receiving.exportBuyPriceHistory');
    Route::get('/receiving/export-buy-price-history/status/{id}', [ReceivingController::class, 'exportBuyPriceHistoryStatus'])->name('receiving.exportBuyPriceHistory.status');
    Route::get('/receiving/export-buy-price-history/download/{id}', [ReceivingController::class, 'exportBuyPriceHistoryDownload'])->name('receiving.exportBuyPriceHistory.download');
    Route::post('/receiving/update-master-price', [ReceivingController::class, 'updateMasterPrice'])->name('receiving.updateMasterPrice');
    Route::get('/receiving/orderhistory', [ReceivingController::class, 'orderhistory'])->name('receiving.orderhistory');
    Route::get('/receiving/getorderhistory', [ReceivingController::class, 'getorderhistory'])->name('receiving.getorderhistory');

    Route::get('/receiving/orders', [ReceivingController::class, 'orders'])->name('receiving.orders');
    Route::get('/receiving/{order}/printspbfinal', [ReceivingController::class, 'printSPBFinal'])
        ->name('orderfinal.print');
    Route::get('/receiving/{order}/printspbfinal/creditor/{creditorCode}', [ReceivingController::class, 'printSPBFinalByCreditor'])
        ->name('orderfinal.print.creditor');
    Route::get('/receiving/{order}/printspbfinal/faktur/{receivingDetailsId}', [ReceivingController::class, 'printSPBFinalByFaktur'])
        ->name('orderfinal.print.faktur');
    Route::get('/receiving/{order}/printspbfinal/item/{orderItem}', [ReceivingController::class, 'printSPBFinalByItem'])
        ->name('orderfinal.print.item');
    Route::get('/receiving/{order}/printorders', [ReceivingController::class, 'printOrders'])
        ->name('orderfinal.printorders');
    Route::get('/orders-tracking', [OrdersTrackingController::class, 'index'])->name('orders-tracking.index');
    Route::get('/orders-tracking/data', [OrdersTrackingController::class, 'data'])->name('orders-tracking.data');
    Route::get('/orders-tracking/target-orders', [OrdersTrackingController::class, 'targetOrders'])
        ->name('orders-tracking.target-orders');
    Route::post('/orders-tracking/consolidate', [OrdersTrackingController::class, 'consolidate'])
        ->name('orders-tracking.consolidate');
    Route::post('/orders-tracking/cancel-consolidation', [OrdersTrackingController::class, 'cancelConsolidation'])
        ->name('orders-tracking.cancel-consolidation');
    // ================================ Statistic ================================

    // INVOICES (Tagihan)
    Route::prefix('invoices')->name('invoices.')->group(function () {
        Route::get('/', [InvoicesController::class, 'index'])->name('index');
        Route::get('/get', [InvoicesController::class, 'getInvoices'])->name('get');
        Route::get('/getall', [InvoicesController::class, 'getAllInvoices'])->name('getall');
        Route::post('/klaim/{id}', [InvoicesController::class, 'klaim'])->name('klaim');
    });

    // Hutang Dagang
    Route::prefix('orders-payment')->name('orders-payment.')->group(function () {
        Route::get('/', [OrdersPayment::class, 'index'])->name('index');
        Route::get('/get', [OrdersPayment::class, 'getOrdersPayment'])->name('get');
        Route::post('/selesai/{id}', [OrdersPayment::class, 'selesai'])->name('selesai');
    });

    // SAHABAT Finances (Dedicated ERP Module)
    Route::prefix('finance')->name('finance.')->middleware(['role:Finance|General Manager|administrator|HO'])->group(function () {
        Route::get('/', [\App\Http\Controllers\FinanceController::class, 'index'])->name('index');
        Route::get('/hutang', [\App\Http\Controllers\FinanceController::class, 'hutang'])->name('hutang');
        Route::get('/hutang/{id}/detail', [\App\Http\Controllers\FinanceController::class, 'hutangDetail'])->where('id', '[0-9]+|OB-[0-9]+')->name('hutang.detail');
        Route::post('/hutang/opening', [\App\Http\Controllers\FinanceController::class, 'storeOpeningHutang'])->name('hutang.opening.store');
        Route::delete('/hutang/opening/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyOpeningInvoice'])->whereNumber('id')->name('hutang.opening.destroy');
        Route::get('/cash', [\App\Http\Controllers\FinanceController::class, 'cash'])->name('cash');
        Route::get('/cashflow', [\App\Http\Controllers\FinanceController::class, 'cashflow'])->name('cashflow');
        Route::get('/cashflow/export', [\App\Http\Controllers\FinanceController::class, 'exportCashflow'])->name('cashflow.export');
        Route::get('/cashflow/monitoring-export', [\App\Http\Controllers\FinanceController::class, 'exportMonitoringPenjualan'])->name('cashflow.monitoring-export');
        Route::get('/cashflow/kinerja-export', [\App\Http\Controllers\FinanceController::class, 'exportKinerjaOmzet'])->name('cashflow.kinerja-export');
        Route::get('/cashflow/trade-export', [\App\Http\Controllers\FinanceController::class, 'exportCashflowTrade'])->name('cashflow.trade-export');
        Route::get('/cashflow/neraca-export', [\App\Http\Controllers\FinanceController::class, 'exportNeraca'])->name('cashflow.neraca-export');
        Route::post('/setoran', [\App\Http\Controllers\FinanceController::class, 'storeSetoran'])->name('setoran.store');
        Route::post('/tarik-tunai', [\App\Http\Controllers\FinanceController::class, 'storeTarikTunai'])->name('tarikTunai.store');
        Route::post('/transfer-bank', [\App\Http\Controllers\FinanceController::class, 'storeTransferBank'])->name('transferBank.store');
        Route::get('/konsinyasi', [\App\Http\Controllers\FinanceController::class, 'konsinyasi'])->name('konsinyasi');
        Route::get('/piutang', [\App\Http\Controllers\FinanceController::class, 'piutang'])->name('piutang');
        Route::get('/piutang/{id}/detail', [\App\Http\Controllers\FinanceController::class, 'piutangDetail'])->where('id', '[0-9]+|OB-[0-9]+')->name('piutang.detail');
        Route::post('/piutang/opening', [\App\Http\Controllers\FinanceController::class, 'storeOpeningPiutang'])->name('piutang.opening.store');
        Route::delete('/piutang/opening/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyOpeningInvoice'])->whereNumber('id')->name('piutang.opening.destroy');
        Route::get('/kas-bank', [\App\Http\Controllers\FinanceController::class, 'kasBank'])->name('kasBank');
        Route::get('/jasa', [\App\Http\Controllers\FinanceController::class, 'jasa'])->name('jasa');
        Route::get('/pendapatan-lain-lain', [\App\Http\Controllers\FinanceController::class, 'pendapatanLainLain'])->name('pendapatanLainLain');
        Route::get('/biaya', [\App\Http\Controllers\FinanceController::class, 'biaya'])->name('biaya');
        Route::get('/diskon', [\App\Http\Controllers\FinanceController::class, 'diskon'])->name('diskon');
        Route::get('/cashbond', [\App\Http\Controllers\FinanceController::class, 'cashbond'])->name('cashbond');
        Route::post('/cashbond', [\App\Http\Controllers\FinanceController::class, 'storeCashbond'])->name('cashbond.store');
        Route::put('/cashbond/{id}', [\App\Http\Controllers\FinanceController::class, 'updateCashbond'])->name('cashbond.update');
        Route::post('/cashbond/{id}/settle', [\App\Http\Controllers\FinanceController::class, 'settleCashbond'])->name('cashbond.settle');
        Route::post('/cashbond/{id}/reopen', [\App\Http\Controllers\FinanceController::class, 'reopenCashbond'])->name('cashbond.reopen');
        Route::delete('/cashbond/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyCashbond'])->name('cashbond.destroy');
        Route::get('/accounts', [\App\Http\Controllers\FinanceController::class, 'accounts'])->name('accounts');

        Route::post('/payments', [\App\Http\Controllers\FinanceController::class, 'storePayment'])->name('payments.store');
        Route::post('/consignment-payments', [\App\Http\Controllers\FinanceController::class, 'storeConsignmentPayment'])->name('consignmentPayments.store');
        Route::post('/consignment-bulk-payments', [\App\Http\Controllers\FinanceController::class, 'storeBulkConsignmentPayments'])->name('consignmentPayments.bulkStore');
        Route::post('/bulk-payments', [\App\Http\Controllers\FinanceController::class, 'storeBulkPayments'])->name('payments.bulkStore');
        Route::post('/hutang/import-payments', [\App\Http\Controllers\FinanceController::class, 'importHutangPayments'])->name('hutang.importPayments');
        Route::post('/hutang/import-payments/preview', [\App\Http\Controllers\FinanceController::class, 'previewImportHutangPayments'])->name('hutang.previewImportPayments');
        Route::get('/hutang/import-template', [\App\Http\Controllers\FinanceController::class, 'downloadHutangPaymentTemplate'])->name('hutang.importTemplate');
        Route::get('/hutang/import-unpaid-template', [\App\Http\Controllers\FinanceController::class, 'downloadHutangUnpaidTemplate'])->name('hutang.importUnpaidTemplate');
        Route::post('/accounts', [\App\Http\Controllers\FinanceController::class, 'storeAccount'])->name('accounts.store');
        Route::put('/accounts/{id}', [\App\Http\Controllers\FinanceController::class, 'updateAccount'])->name('accounts.update');
        Route::delete('/accounts/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyAccount'])->name('accounts.destroy');
        Route::post('/cash-payment', [\App\Http\Controllers\FinanceController::class, 'assignCashAccount'])->name('cash.assign');
        Route::post('/bulk-cash-payment', [\App\Http\Controllers\FinanceController::class, 'assignBulkCashAccount'])->name('cash.bulkAssign');
        Route::put('/payments/{id}/account', [\App\Http\Controllers\FinanceController::class, 'updatePaymentAccount'])->name('payments.updateAccount');
        Route::post('/piutang-payments', [\App\Http\Controllers\FinanceController::class, 'storePiutangPayment'])->name('piutang.store');
        Route::get('/saldo-awal/estimate', [\App\Http\Controllers\FinanceController::class, 'estimateSaldoAwal'])->name('saldoAwal.estimate');
        Route::get('/opening-balance-preview', [\App\Http\Controllers\FinanceController::class, 'previewOpeningBalance'])->name('opening.preview');
        Route::post('/saldo-awal', [\App\Http\Controllers\FinanceController::class, 'storeSaldoAwal'])->name('saldoAwal.store');
        Route::get('/kas-bank/opname-preview', [\App\Http\Controllers\FinanceController::class, 'previewOpnameBalances'])->name('kasBank.opnamePreview');
        Route::post('/kas-bank/adjust-balance', [\App\Http\Controllers\FinanceController::class, 'adjustBalance'])->name('kasBank.adjustBalance');
        Route::post('/kas-bank/backfill-penjualan-tunai', [\App\Http\Controllers\FinanceController::class, 'backfillPenjualanTunai'])->name('kasBank.backfillPenjualanTunai');
        Route::post('/kas-bank/backfill-penjualan-non-tunai', [\App\Http\Controllers\FinanceController::class, 'backfillPenjualanNonTunai'])->name('kasBank.backfillPenjualanNonTunai');
        Route::post('/kas-bank/backfill-ongkir', [\App\Http\Controllers\FinanceController::class, 'backfillOngkirTalangan'])->name('kasBank.backfillOngkir');
        Route::post('/pendapatan-lain-lain', [\App\Http\Controllers\FinanceController::class, 'storePendapatanLainLain'])->name('pendapatanLainLain.store');
        Route::put('/pendapatan-lain-lain/{id}', [\App\Http\Controllers\FinanceController::class, 'updatePendapatanLainLain'])->name('pendapatanLainLain.update');
        Route::delete('/pendapatan-lain-lain/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyPendapatanLainLain'])->name('pendapatanLainLain.destroy');
        Route::post('/bulk-piutang-payments', [\App\Http\Controllers\FinanceController::class, 'bulkPiutangPayment'])->name('piutang.bulkStore');
        Route::post('/piutang/import-payments', [\App\Http\Controllers\FinanceController::class, 'importPiutangPayments'])->name('piutang.importPayments');
        Route::post('/piutang/import-payments/preview', [\App\Http\Controllers\FinanceController::class, 'previewImportPiutangPayments'])->name('piutang.previewImportPayments');
        Route::get('/piutang/import-template', [\App\Http\Controllers\FinanceController::class, 'downloadPiutangPaymentTemplate'])->name('piutang.importTemplate');
        Route::get('/piutang/import-unpaid-template', [\App\Http\Controllers\FinanceController::class, 'downloadPiutangUnpaidTemplate'])->name('piutang.importUnpaidTemplate');

        Route::post('/biaya', [\App\Http\Controllers\FinanceController::class, 'storeBiaya'])->name('biaya.store');
        Route::put('/biaya/{id}', [\App\Http\Controllers\FinanceController::class, 'updateBiaya'])->name('biaya.update');
        Route::delete('/biaya/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyBiaya'])->name('biaya.destroy');
        Route::get('/export/biaya', [\App\Http\Controllers\FinanceController::class, 'exportBiaya'])->name('export.biaya');
        Route::get('/export/kas-bank', [\App\Http\Controllers\FinanceController::class, 'exportKasBank'])->name('export.kasBank');
        Route::get('/export/jasa', [\App\Http\Controllers\FinanceController::class, 'exportJasa'])->name('export.jasa');
        Route::post('/diskon', [\App\Http\Controllers\FinanceController::class, 'storeDiskon'])->name('diskon.store');
        Route::put('/diskon/{id}', [\App\Http\Controllers\FinanceController::class, 'updateDiskon'])->name('diskon.update');
        Route::delete('/diskon/{id}', [\App\Http\Controllers\FinanceController::class, 'destroyDiskon'])->name('diskon.destroy');
        Route::get('/export/piutang', [\App\Http\Controllers\FinanceController::class, 'exportPiutang'])->name('export.piutang');
        Route::get('/export/hutang', [\App\Http\Controllers\FinanceController::class, 'exportHutang'])->name('export.hutang');
        Route::get('/export/cash', [\App\Http\Controllers\FinanceController::class, 'exportCash'])->name('export.cash');
        Route::post('/hutang/bulk-submit', [\App\Http\Controllers\FinanceController::class, 'bulkSubmitHutang'])->name('hutang.bulk-submit');
        Route::post('/piutang/bulk-submit', [\App\Http\Controllers\FinanceController::class, 'bulkSubmitPiutang'])->name('piutang.bulk-submit');
        Route::post('/hutang/{id}/submit', [\App\Http\Controllers\FinanceController::class, 'submitHutang'])->name('hutang.submit');
        Route::post('/piutang/{id}/submit', [\App\Http\Controllers\FinanceController::class, 'submitPiutang'])->name('piutang.submit');
    });

    // Ketentuan Retur & Input Data Retur (Dapat diakses oleh administrator, General Manager, Gudang PMI, dan Koordinator)
    Route::prefix('finance')->name('finance.')->middleware(['auth', 'role:administrator|General Manager|Gudang PMI|Koordinator|koordinator'])->group(function () {
        // Master Ketentuan Retur
        Route::prefix('return-policies')->name('returnPolicies.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Finance\ReturnPolicyController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\ReturnPolicyController::class, 'store'])->name('store');
            Route::put('/{id}', [\App\Http\Controllers\Finance\ReturnPolicyController::class, 'update'])->name('update');
            Route::delete('/{id}', [\App\Http\Controllers\Finance\ReturnPolicyController::class, 'destroy'])->name('destroy');
            Route::get('/export', [\App\Http\Controllers\Finance\ReturnPolicyController::class, 'export'])->name('export');
        });

        // Monitoring Retur Beli / Input Data Retur
        Route::prefix('purchase-returns')->name('purchaseReturns.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'store'])->name('store');
            Route::get('/search-invoices', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'searchInvoices'])->name('searchInvoices');
            Route::get('/invoice-items/{id}', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'getInvoiceItems'])->name('invoiceItems');
            Route::get('/search-medicines', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'searchMedicines'])->name('searchMedicines');
            Route::post('/items/{id}/confirm', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'confirmItem'])->name('confirmItem');
            Route::post('/items/{id}/change-status', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'changeItemStatus'])->name('changeItemStatus');
            Route::get('/items/{id}/batches', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'getItemBatches'])->name('itemBatches');
            Route::put('/items/{id}', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'updateItem'])->name('updateItem');
            Route::delete('/items/{id}', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'destroyItem'])->name('destroyItem');
            Route::get('/export', [\App\Http\Controllers\Finance\PurchaseReturnController::class, 'export'])->name('export');
        });
    });

    Route::get('/compositions/select', [CompositionsController::class, 'select'])->name('composition.select');
    Route::get('/factories/select', [FactoriesController::class, 'select'])->name('factories.select');
    Route::get('/categories/select', [CategoriesController::class, 'select'])->name('categories.select');
    Route::get('/creditors/select', [CreditorsController::class, 'select'])->name('creditors.select');
    Route::get('locations/select', [LocationsController::class, 'select'])->name('locations.select');
    Route::get('/items/select', [ItemsController::class, 'select'])->name('items.select');
    Route::post('/items', [ItemsController::class, 'store'])->name('items.store');

    // ================================ Profile & Staff Stats ================================
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');

    Route::middleware('role:General Manager')->group(function () {
        Route::get('/staff-stats', [StaffStatsController::class, 'index'])
            ->name('admin.staff-stats-page');
        Route::get('/staff-stats/data', [StaffStatsController::class, 'data'])
            ->name('admin.staff-stats');
        Route::get('/staff-stats/summary', [StaffStatsController::class, 'summary'])
            ->name('admin.staff-stats.summary');
    });
});

Route::get('/products/search', [SalesController::class, 'search'])
    ->middleware('auth')
    ->name('products.search');

Route::get('/debtors/search', [SalesController::class, 'searchDebtors'])
    ->middleware('auth')
    ->name('debtors.search');

Route::get('/patients/search', [SalesController::class, 'searchPatients'])
    ->middleware('auth')
    ->name('patients.search');

Route::post('/patients/activate-existing', [SalesController::class, 'activateExistingPatient'])
    ->middleware('auth')
    ->name('patients.activateExisting');

Route::get('/doctors/search', [SalesController::class, 'searchDoctors'])
    ->middleware('auth')
    ->name('doctors.search');

Route::post('/qz/sign', function (\Illuminate\Http\Request $request) {
    \Log::info('QZ SIGN REQUEST', [
        'data' => $request->input('data')
    ]);

    // existing code...

    $privateKeyPath = storage_path('app/new_qz/private-key.pem');

    if (!file_exists($privateKeyPath)) {
        return response()->json([
            'error' => 'Private key not found'
        ], 500);
    }

    $privateKey = openssl_pkey_get_private(
        file_get_contents($privateKeyPath)
    );

    if (!$privateKey) {
        return response()->json([
            'error' => 'Unable to load private key'
        ], 500);
    }

    $data = $request->input('data');

    $success = openssl_sign(
        $data,
        $signature,
        $privateKey,
        OPENSSL_ALGO_SHA256
    );

    if (!$success) {
        return response()->json([
            'error' => 'Signing failed'
        ], 500);
    }
    \Log::info('QZ SIGN SUCCESS');
    return response()->json([
        'signature' => base64_encode($signature)
    ]);
})->middleware('auth');
