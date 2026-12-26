<?php

use App\Http\Controllers\DemoController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LoginsController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::post('session', [SessionController::class, 'store']);
    if (config('demo.on')) {
        Route::post('demo/session', [DemoController::class, 'enter']);
        Route::middleware('auth')->group(function () {
            Route::get('demo/workbooks', [DemoController::class, 'index']);
            Route::get('demo/workbooks/{key}', [DemoController::class, 'show']);
            Route::post('demo/workbooks/{key}', [DemoController::class, 'import']);
        });
    }

    Route::middleware('auth')->group(function () {
        Route::get('session', [SessionController::class, 'show']);
        Route::delete('session', [SessionController::class, 'destroy']);

        Route::get('imports', [ImportController::class, 'index']);
        Route::get('imports/{id}', [ImportController::class, 'show'])->whereNumber('id');
        Route::post('imports', [ImportController::class, 'store']);
        Route::post('imports/{id}/preview', [ImportController::class, 'preview'])->whereNumber('id');
        Route::post('imports/{id}/commit', [ImportController::class, 'commit'])->whereNumber('id');
        Route::post('imports/{id}/answer', [ImportController::class, 'answer'])->whereNumber('id');
        Route::post('imports/{id}/undo', [ImportController::class, 'undo'])->whereNumber('id');

        Route::get('logins', [LoginsController::class, 'index']);
        Route::post('logins', [LoginsController::class, 'store']);
        Route::patch('logins/{id}', [LoginsController::class, 'update'])->whereNumber('id');
        Route::delete('logins/{id}', [LoginsController::class, 'destroy'])->whereNumber('id');

        Route::get('overview', [OfficeController::class, 'overview']);
        Route::get('export', [OfficeController::class, 'export']);
        Route::post('hours', [OfficeController::class, 'addHours']);
        Route::post('customers', [OfficeController::class, 'addCustomer']);
        Route::post('jobs', [OfficeController::class, 'addJob']);
        Route::post('quotes', [OfficeController::class, 'addQuote']);
        Route::post('quotes/{id}/accept', [OfficeController::class, 'acceptQuote'])->whereNumber('id');
        Route::post('invoices', [OfficeController::class, 'draftInvoice']);
        Route::post('invoices/{id}/issue', [OfficeController::class, 'issueInvoice'])->whereNumber('id');
        Route::post('invoices/{id}/credit', [OfficeController::class, 'creditInvoice'])->whereNumber('id');
        Route::put('invoices/{id}/lines', [OfficeController::class, 'redraftInvoice'])->whereNumber('id');
        Route::delete('invoices/{id}', [OfficeController::class, 'discardInvoice'])->whereNumber('id');
        Route::get('{list}', [OfficeController::class, 'index']);
        Route::get('{list}/{id}', [OfficeController::class, 'show'])->whereNumber('id');
        Route::get('{list}/{id}/history', [OfficeController::class, 'history'])->whereNumber('id');
        Route::patch('{list}/{id}', [OfficeController::class, 'update'])->whereNumber('id');
    });
});

Route::view('/{any?}', 'app')->where('any', '^(?!api).*$')->name('login');
