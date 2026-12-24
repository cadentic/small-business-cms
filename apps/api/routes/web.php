<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Builder\MenuController;
use App\Http\Controllers\Builder\PageController;
use App\Http\Controllers\ContactUsController;
use App\Http\Controllers\DownloadResourcesController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LandingPages;
use App\Http\Controllers\MailController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\SaveFormDataController;
use App\Http\Controllers\SearchQuestionsController;
use App\Http\Controllers\TransactionHistoryController;
use App\Http\Controllers\WhatsappNotificationsController;
use App\Http\Middleware\SyncLegacyPage;
use Illuminate\Support\Facades\Route;

// Page and data file names may only use letters, digits, "_" and "-",
// so a request can never reach a path outside its folder.
Route::pattern('fileName', '[A-Za-z0-9_-]+');
Route::pattern('file', '[A-Za-z0-9_-]+');
Route::pattern('id', '[0-9]+');
Route::pattern('ticket_id', '[0-9]+');
Route::pattern('template', '[A-Za-z0-9_-]{1,80}');
Route::pattern('name', '[A-Za-z0-9_-]{1,80}');
Route::pattern('uid', '[A-Za-z0-9_-]{1,80}');
Route::pattern('section', '[A-Za-z0-9_-]{1,80}');
Route::pattern('menu', '[A-Za-z0-9_-]{1,80}');

Route::get('/', [IndexController::class, 'index']);

/*
| Public site
*/
Route::controller(IndexController::class)->group(function () {
    Route::get('/client_main/{fileName}', 'gotoMain');
    Route::get('/client_inner/{fileName}', 'gotoInner');
    Route::get('/client_inner2/{fileName}', 'gotoInner2');
    Route::get('/client_inner3/{fileName}', 'gotoInner3');
    Route::get('/client_inner4/{fileName}', 'gotoInner4');
    Route::get('/client_innerblank/{fileName}', 'gotoInnerblank');
    Route::get('/client_innerblank2/{fileName}', 'gotoInnerblank2');

    Route::get('/import_menu', 'import_menu');
    Route::get('/import_client_main', 'import_client_main');

    // Registration
    Route::get('/employeeregistration', 'gotoLoginOne');
    Route::get('/businessproject', 'gotoLoginTwo');
    Route::get('/businessregistration', 'gotoLoginThree');
    Route::get('/employeeproject', 'gotoLoginFour');
    Route::post('/employeeregistration', 'postLoginOne')->middleware('throttle:10,1');
    Route::post('/businessregistration', 'postLoginThree')->middleware('throttle:10,1');
    Route::post('/businessproject', 'postLoginTwo')->middleware('throttle:10,1');
    Route::post('/employeeproject', 'postLoginFour')->middleware('throttle:10,1');
    Route::post('/sendotp', 'sendOtp')->middleware('throttle:5,1');
    Route::post('/validateotp', 'validateOtp')->middleware('throttle:10,1');

    // Sign in
    Route::view('/login', 'login');
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::get('/logout', 'logout');
});

Route::post('/sendemail', [MailController::class, 'sendEmail'])->middleware('throttle:5,1');
Route::post('/validateemail', [MailController::class, 'validateEmail'])->middleware('throttle:10,1');

Route::get('whatsapp', [WhatsappNotificationsController::class, 'index']);
Route::get('/enquiry', [EnquiryController::class, 'index']);
Route::post('/enquiry', [EnquiryController::class, 'post'])->middleware('throttle:10,1');

Route::get('searchfaq', [SearchQuestionsController::class, 'index']);
Route::get('forgot-password', [PasswordController::class, 'renew']);
Route::get('download', [DownloadResourcesController::class, 'index']);

Route::controller(ContactUsController::class)->group(function () {
    Route::get('contact', 'index');
    Route::get('contact/{ticket_id}', 'show');
    Route::post('contact/{ticket_id}', 'update')->middleware('throttle:10,1');
    Route::get('contact-us', 'create');
    Route::post('contact-us', 'createPost')->middleware('throttle:5,1');
});

Route::get('transaction-history', [TransactionHistoryController::class, 'getHistory']);

// Writes to whitelisted settings files; the controller decides which need an admin.
Route::post('save-json/{file}', [SaveFormDataController::class, 'save'])->middleware('throttle:30,1');

Route::get('/employee', [IndexController::class, 'gotoEmployee'])->middleware('role:admin,employee');

/*
| Signed-in users (admin, employee or business)
*/
Route::middleware('role:admin,employee,business')->group(function () {
    Route::get('/createinvoice', [InvoiceController::class, 'create']);
    Route::get('/allinvoices', [InvoiceController::class, 'showAll']);
    Route::post('/invoice/create', [InvoiceController::class, 'invoiceCreate']);
    Route::get('/invoices/all', [AdminController::class, 'getInvoices']);
    Route::get('/products/all', [AdminController::class, 'getProducts']);
});

/*
| Admin only
*/
Route::middleware('role:admin')->group(function () {
    Route::controller(LandingPages::class)->prefix('admin')->middleware(SyncLegacyPage::class)->group(function () {
        Route::get('/formA/{fileName}', 'gotoFormA');
        Route::post('/formA/{fileName}', 'formPost');
        Route::get('/innerForm/{fileName}', 'innerForm');
        Route::post('/innerForm/{fileName}', 'innerPost');
        Route::get('/innerForm2/{fileName}', 'innerForm2');
        Route::post('/innerForm2/{fileName}', 'innerPost2');
        Route::get('/innerForm3/{fileName}', 'innerForm3');
        Route::post('/innerForm3/{fileName}', 'innerPost3');
        Route::get('/innerForm4/{fileName}', 'innerForm4');
        Route::post('/innerForm4/{fileName}', 'innerPost4');
        Route::get('/innerFormBlank/{fileName}', 'innerFormBlank');
        Route::post('/innerFormBlank/{fileName}', 'innerPostBlank');
        Route::get('/innerFormBlank1/{fileName}', 'innerFormBlank1');
        Route::post('/innerFormBlank1/{fileName}', 'innerPostBlank1');
    });

    Route::get('/admin', [IndexController::class, 'gotoAdmin']);
    Route::get('/admin/{any}', [IndexController::class, 'gotoAdmin'])->where('any', '.*');

    Route::post('/export_menu', [IndexController::class, 'export_menu']);
    Route::post('/product/add', [AdminController::class, 'addProduct']);
    Route::post('save-to-json', [ContactUsController::class, 'save_to_json']);

    Route::controller(IndexController::class)->group(function () {
        Route::get('/businessregistration/validate/{id}', 'validateBusiness');
        Route::get('/employeeregistration/validate/{id}', 'validateEmployee');
        Route::get('/businessregistration/show/{id}', 'showBusiness');
        Route::get('/employeeregistration/show/{id}', 'showEmployee');
    });
});

/*
| Page and menu builder API (JSON). Reads are public, writes need an admin session.
*/
Route::prefix('api/builder')->group(function () {
    // Who is signed in, so the builder screens know whether to show the editor.
    Route::get('me', fn (Illuminate\Http\Request $request) => response()->json([
        'role' => $request->session()->get('role'),
        'name' => $request->session()->get('name'),
    ]));

    Route::controller(PageController::class)->group(function () {
        Route::get('site', 'site');
        Route::get('templates', 'templates');
        Route::get('templates/{template}', 'template');
        Route::get('sections', 'library');
        Route::get('sections/{section}/usage', 'usage');
        Route::get('pages', 'index');
        Route::get('pages/{template}/{name}', 'show');
    });

    Route::controller(MenuController::class)->group(function () {
        Route::get('menus', 'index');
        Route::get('menus/{menu}', 'show');
    });

    Route::middleware(['role:admin', 'throttle:120,1'])->group(function () {
        Route::controller(PageController::class)->group(function () {
            Route::put('site', 'saveSite');
            Route::put('templates/{template}', 'saveTemplate');

            Route::post('sections', 'storeLibrary');
            Route::put('sections/{section}', 'updateLibrary');
            Route::delete('sections/{section}', 'destroyLibrary');

            Route::post('pages/{template}', 'store');
            Route::put('pages/{template}/{name}', 'update');
            Route::put('pages/{template}/{name}/order', 'reorder');
            Route::post('pages/{template}/{name}/sections', 'addSection');
            Route::put('pages/{template}/{name}/sections/{uid}', 'updateSection');
            Route::post('pages/{template}/{name}/sections/{uid}/detach', 'detachSection');
            Route::post('pages/{template}/{name}/sections/{uid}/share', 'shareSection');
            Route::delete('pages/{template}/{name}/sections/{uid}', 'removeSection');
        });

        // Sign-ups waiting for approval (passwords left out).
        Route::get('registrations', function () {
            $list = fn (string $folder) => collect(App\Support\JsonStore::read(App\Support\JsonStore::privatePath("{$folder}/user.json")))
                ->map(fn ($u) => collect((array) $u)->except('password')->all())->values();

            return response()->json(['employee' => $list('employeeregistration'), 'business' => $list('businessregistration')]);
        });

        Route::controller(MenuController::class)->group(function () {
            Route::put('menus/{menu}', 'update');
            Route::post('menus/{menu}/move', 'move');
        });
    });
});
