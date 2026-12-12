<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CsvController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MobileAuthController;
use App\Http\Controllers\RecurringCronController;
use App\Http\Controllers\RecurringRuleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavingsGoalController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransferController;
use App\Http\Middleware\FinanceWriteLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::get('/user', function (Request $request) {
    return response()->json($request->user());
})->middleware('auth:sanctum');

// Token authentication for the mobile app (the web app uses the session routes in web.php).
Route::prefix('mobile')->group(function () {
    Route::post('/register', [MobileAuthController::class, 'register'])->middleware('throttle:registration');
    Route::post('/login', [MobileAuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/logout', [MobileAuthController::class, 'logout'])->middleware('auth:sanctum');
});

// Recurring processing triggered by an external cron where no scheduler runs.
Route::post('/cron/recurring', RecurringCronController::class)->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', FinanceWriteLock::class])->group(function () {
    Route::get('/activity', [TransactionController::class, 'activity']);
    Route::get('/activity/export', [CsvController::class, 'export']);
    Route::post('/activity/import/preview', [CsvController::class, 'preview'])->middleware('throttle:10,1');
    Route::post('/activity/import', [CsvController::class, 'store'])->middleware('throttle:10,1');
    Route::apiResource('savings-goals', SavingsGoalController::class)->except(['show']);
    Route::get('/reports', [ReportController::class, 'show']);
    Route::apiResource('budgets', BudgetController::class)->except(['show']);
    Route::apiResource('recurring-rules', RecurringRuleController::class)->except(['show']);
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/settings', [SettingsController::class, 'update']);
    Route::apiResource('accounts', AccountController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::get('accounts/{account}/history', [TransactionController::class, 'history']);
    Route::apiResource('transactions', TransactionController::class);
    Route::apiResource('transfers', TransferController::class);
});
