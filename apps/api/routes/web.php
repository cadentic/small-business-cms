<?php

use App\Http\Controllers\Builder\AccessController;
use App\Http\Controllers\Builder\AdminController as DashboardController;
use App\Http\Controllers\Builder\ApiKeyController;
use App\Http\Controllers\Builder\MenuController;
use App\Http\Controllers\Builder\PageController;
use App\Http\Controllers\Builder\RegistrationController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WhatsAppController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Page and data file names may only use letters, digits, "_" and "-",
// so a request can never reach a path outside its folder.
Route::pattern('id', '[0-9]+');
Route::pattern('ticket', '[0-9]{6,12}');
Route::pattern('enquiry', '[A-Za-z0-9-]{1,40}');
Route::pattern('invoice', '[a-z0-9-]{1,40}');
Route::pattern('product', '[a-z0-9-]{1,40}');
Route::pattern('kind', 'employee|business');
Route::pattern('role', '[a-z][a-z0-9_]{1,39}');
Route::pattern('template', '[A-Za-z0-9_-]{1,80}');
Route::pattern('name', '[A-Za-z0-9_-]{1,80}');
Route::pattern('uid', '[A-Za-z0-9_-]{1,80}');
Route::pattern('section', '[A-Za-z0-9_-]{1,80}');
Route::pattern('version', '[0-9]{8}-[0-9]{6}-[0-9]{6}');
Route::pattern('menu', '[A-Za-z0-9_-]{1,80}');

/*
| The Nuxt app (apps/web) renders every page and forwards the rest here: form posts,
| the content JSON under /json, uploads and the JSON API below.
*/
Route::controller(IndexController::class)->group(function () {
    // Registration
    Route::post('/employeeregistration', 'postLoginOne')->middleware(['throttle:10,1', 'public.form:email']);
    Route::post('/businessregistration', 'postLoginThree')->middleware(['throttle:10,1', 'public.form:email']);
    Route::post('/businessproject', 'postLoginTwo')->middleware('throttle:10,1');
    Route::post('/employeeproject', 'postLoginFour')->middleware('throttle:10,1');
    Route::post('/sendotp', 'sendOtp')->middleware(['throttle:5,1', 'public.form:mobile,code']);
    Route::post('/validateotp', 'validateOtp')->middleware('throttle:10,1');

    // Sign in
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::post('/logout', 'logout');
});

// Email codes for the public forms. Sending one passes the same spam checks as the forms.
Route::post('/sendemail', [MailController::class, 'sendEmail'])->middleware(['throttle:5,1', 'public.form:email,code']);
Route::post('/validateemail', [MailController::class, 'validateEmail'])->middleware('throttle:10,1');

// Public forms: email code (unless signed in or sent with an API key) and spam checks.
Route::get('/api/forms/start', [MailController::class, 'start'])->middleware('throttle:60,1');
Route::get('/api/forms/captcha', [MailController::class, 'captcha'])->middleware('throttle:60,1');
Route::post('/enquiry', [EnquiryController::class, 'post'])->middleware(['throttle:10,1', 'public.form:email']);

// WhatsApp choices, for numbers confirmed by a texted code or a signed-in account.
Route::get('/api/whatsapp', [WhatsAppController::class, 'show']);
Route::post('/api/whatsapp', [WhatsAppController::class, 'save'])->middleware('throttle:10,1');
Route::get('/api/builder/whatsapp', [WhatsAppController::class, 'index'])->middleware('can:enquiries.view');

// Support tickets: anyone may open one; reading and replying is checked per ticket.
Route::controller(TicketController::class)->group(function () {
    Route::post('contact-us', 'store')->middleware(['throttle:5,1', 'public.form:mail']);
    Route::post('contact/{ticket}', 'update')->middleware('throttle:10,1');
    Route::get('api/tickets', 'index');
    Route::get('api/tickets/{ticket}', 'show')->middleware('throttle:60,1');
    Route::get('api/tickets/{ticket}/files/{file}', 'file')->middleware('throttle:60,1')->where('file', '[0-9a-z]{26}');
    Route::post('api/tickets/{ticket}/reply', 'reply')->middleware('can:tickets.reply');
    Route::put('api/tickets/{ticket}/status', 'status')->middleware('can:tickets.reply');
});

/*
| Signed-in customers and staff. Each action checks its own permission.
*/
Route::get('/api/account', [IndexController::class, 'account'])->middleware('can:own.account');

// Invoices: customers read their own, staff with invoices.manage write them.
Route::controller(InvoiceController::class)->prefix('api')->group(function () {
    Route::get('invoices', 'index');
    Route::get('invoices/{invoice}', 'show');
    Route::get('invoices/{invoice}/pdf', 'pdf');

    Route::middleware('can:invoices.manage')->group(function () {
        Route::get('invoice-customers', 'customers');
        Route::post('invoices', 'store');
        Route::put('invoices/{invoice}', 'update');
        Route::delete('invoices/{invoice}', 'destroy');
        Route::post('invoices/{invoice}/issue', 'issue');
        Route::post('invoices/{invoice}/paid', 'paid');
        Route::post('invoices/{invoice}/void', 'void');
        Route::post('invoices/{invoice}/email', 'email')->middleware('throttle:10,1');

        Route::get('billing', 'seller');
        Route::put('billing', 'saveSeller');
        Route::get('products', 'products');
        Route::post('products', 'saveProduct');
        Route::put('products/{product}', 'saveProduct');
        Route::delete('products/{product}', 'deleteProduct');
    });
});

Route::get('/api/agreement', [IndexController::class, 'agreement']);

// Legal pages (terms, privacy, cookies) and the cookie banner's consent records.
Route::controller(LegalController::class)->group(function () {
    Route::get('/api/legal', 'index');
    Route::get('/api/legal/{slug}', 'show')->where('slug', '[a-z0-9][a-z0-9-]{0,59}');
    Route::post('/api/consent', 'consent')->middleware('throttle:20,1');
});

// Sign-ups: look at one, approve it or decline it (POST, with a reason when declining).
Route::controller(RegistrationController::class)->prefix('api/builder/registrations/{kind}/{id}')->group(function () {
    Route::get('/', 'show')->middleware('can:registrations.view');
    Route::post('approve', 'approve')->middleware('can:registrations.approve');
    Route::post('decline', 'decline')->middleware('can:registrations.approve');
});

/*
| Page and menu builder and admin API (JSON). Page, menu and site reads are public;
| everything else needs the permission named on the route.
*/
Route::prefix('api/builder')->group(function () {
    Route::get('me', [AccessController::class, 'me']);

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

    Route::middleware('throttle:120,1')->group(function () {
        Route::controller(PageController::class)->group(function () {
            Route::put('site', 'saveSite')->middleware('can:site.edit');

            Route::middleware('can:pages.edit')->group(function () {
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
                Route::get('pages/{template}/{name}/history', 'history');
                Route::post('pages/{template}/{name}/discard', 'discard');
                Route::post('pages/{template}/{name}/restore/{version}', 'restore');
            });

            Route::middleware('can:pages.publish')->group(function () {
                Route::post('pages/{template}/{name}/publish', 'publish');
                Route::post('pages/{template}/{name}/unpublish', 'unpublish');
                Route::post('sections/{section}/publish', 'publishUsing');
            });
        });

        Route::controller(MenuController::class)->middleware('can:menus.edit')->group(function () {
            Route::put('menus/{menu}', 'update');
            Route::post('menus/{menu}/move', 'move');
        });

        Route::controller(DashboardController::class)->group(function () {
            Route::get('dashboard', 'dashboard')->middleware('can:dashboard.view');
            Route::get('registrations', 'registrations')->middleware('can:registrations.view');
            Route::get('transactions', 'transactions')->middleware('can:transactions.view');
            Route::get('media', 'media')->middleware('can:media.upload');
            Route::post('media', 'upload')->middleware(['can:media.upload', 'throttle:30,1']);
        });

        Route::controller(EnquiryController::class)->group(function () {
            Route::get('enquiries', 'index')->middleware('can:enquiries.view');
            Route::post('enquiries/{enquiry}/reply', 'reply')->middleware('can:enquiries.reply');
            Route::put('enquiries/{enquiry}/status', 'status')->middleware('can:enquiries.reply');
        });

        Route::controller(LegalController::class)->middleware('can:legal.edit')->prefix('legal')->group(function () {
            Route::get('/', 'admin');
            Route::post('/', 'store');
            Route::put('{slug}', 'update')->where('slug', '[a-z0-9][a-z0-9-]{0,59}');
            Route::post('{slug}/publish', 'publish')->where('slug', '[a-z0-9][a-z0-9-]{0,59}');
            Route::post('{slug}/unpublish', 'unpublish')->where('slug', '[a-z0-9][a-z0-9-]{0,59}');
        });

        Route::controller(ApiKeyController::class)->middleware('can:api_keys.manage')->group(function () {
            Route::get('api-keys', 'index');
            Route::post('api-keys', 'store');
            Route::delete('api-keys/{key}', 'destroy')->where('key', '[0-9a-z]{26}');
        });

        Route::controller(AccessController::class)->group(function () {
            Route::get('roles', 'roles')->middleware('can:users.manage');
            Route::put('roles/{role}', 'saveRole')->middleware('can:roles.manage');
            Route::delete('roles/{role}', 'deleteRole')->middleware('can:roles.manage');
            Route::get('users', 'users')->middleware('can:users.manage');
            Route::put('users/roles', 'setRoles')->middleware('can:users.manage');
            Route::post('users', 'createStaff')->middleware('can:users.manage');
            Route::delete('users', 'removeStaff')->middleware('can:users.manage');
        });
    });
});
