<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Builder\AdminController as DashboardController;
use App\Http\Controllers\Builder\MenuController;
use App\Http\Controllers\Builder\PageController;
use App\Http\Controllers\ContactUsController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MailController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Page and data file names may only use letters, digits, "_" and "-",
// so a request can never reach a path outside its folder.
Route::pattern('id', '[0-9]+');
Route::pattern('ticket_id', '[0-9]+');
Route::pattern('template', '[A-Za-z0-9_-]{1,80}');
Route::pattern('name', '[A-Za-z0-9_-]{1,80}');
Route::pattern('uid', '[A-Za-z0-9_-]{1,80}');
Route::pattern('section', '[A-Za-z0-9_-]{1,80}');
Route::pattern('menu', '[A-Za-z0-9_-]{1,80}');

/*
| The Nuxt app (apps/web) renders every page and forwards the rest here: form posts,
| the content JSON under /json, uploads and the JSON API below.
*/
Route::controller(IndexController::class)->group(function () {
    // Registration
    Route::post('/employeeregistration', 'postLoginOne')->middleware('throttle:10,1');
    Route::post('/businessregistration', 'postLoginThree')->middleware('throttle:10,1');
    Route::post('/businessproject', 'postLoginTwo')->middleware('throttle:10,1');
    Route::post('/employeeproject', 'postLoginFour')->middleware('throttle:10,1');
    Route::post('/sendotp', 'sendOtp')->middleware('throttle:5,1');
    Route::post('/validateotp', 'validateOtp')->middleware('throttle:10,1');

    // Sign in
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::get('/logout', 'logout');
});

Route::post('/sendemail', [MailController::class, 'sendEmail'])->middleware('throttle:5,1');
Route::post('/validateemail', [MailController::class, 'validateEmail'])->middleware('throttle:10,1');

Route::post('/enquiry', [EnquiryController::class, 'post'])->middleware('throttle:10,1');

Route::controller(ContactUsController::class)->group(function () {
    Route::post('contact/{ticket_id}', 'update')->middleware('throttle:10,1');
    Route::post('contact-us', 'createPost')->middleware('throttle:5,1');
});

/*
| Signed-in users (admin, employee or business)
*/
Route::middleware('role:admin,employee,business')->group(function () {
    Route::get('/api/account', [IndexController::class, 'account']);
    Route::post('/invoice/create', [InvoiceController::class, 'invoiceCreate']);
    Route::get('/invoices/all', [AdminController::class, 'getInvoices']);
    Route::get('/products/all', [AdminController::class, 'getProducts']);
});

/*
| Admin only
*/
Route::middleware('role:admin')->group(function () {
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
    Route::get('me', fn (Request $request) => response()->json([
        'role' => $request->session()->get('role'),
        'name' => $request->session()->get('name'),
        'email' => $request->session()->get('email'),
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

        Route::controller(DashboardController::class)->group(function () {
            Route::get('dashboard', 'dashboard');
            Route::get('registrations', 'registrations');
            Route::get('enquiries', 'enquiries');
            Route::get('transactions', 'transactions');
            Route::get('media', 'media');
            Route::post('media', 'upload')->middleware('throttle:30,1');
        });

        Route::controller(MenuController::class)->group(function () {
            Route::put('menus/{menu}', 'update');
            Route::post('menus/{menu}/move', 'move');
        });
    });
});
