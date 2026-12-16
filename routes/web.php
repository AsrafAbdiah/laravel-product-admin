<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ShopActionController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\Web\ActivityController;
use App\Http\Controllers\Web\CategoryController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\ExportController;
use App\Http\Controllers\Web\InvitationController;
use App\Http\Controllers\Web\MarketingController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\OnboardingController;
use App\Http\Controllers\Web\PrivacyController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\SearchController;
use App\Http\Controllers\Web\SettingsController;
use App\Http\Controllers\Web\ShopMembershipController;
use App\Http\Controllers\Web\TeamController;
use Illuminate\Support\Facades\Route;

// Login, logout, sign-up, password reset, email verification and two-factor
// routes come from Laravel Fortify (see config/fortify.php).

// The public website, for visitors and signed-in users alike.
Route::controller(MarketingController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/pricing', 'pricing')->name('pricing');
    Route::get('/terms', 'terms')->name('terms');
    Route::get('/privacy', 'privacy')->name('privacy');
});

// The platform admin area, for BandarOS staff only (anyone else gets a 404).
// No "team" middleware: these pages look across every shop on purpose.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'verified'])->group(function () {
    // Where an admin sets up two-factor login, so it must not require it.
    Route::get('/account', AccountController::class)->middleware('platform.admin:setup')->name('account');

    Route::middleware('platform.admin')->group(function () {
        Route::get('/', OverviewController::class)->name('overview');
        Route::get('/shops', [AdminShopController::class, 'index'])->name('shops.index');
        Route::get('/shops/{team}', [AdminShopController::class, 'show'])->name('shops.show');
        Route::put('/shops/{team}/plan', [ShopActionController::class, 'updatePlan'])->name('shops.plan');
        Route::post('/shops/{team}/suspension', [ShopActionController::class, 'suspend'])->name('shops.suspend');
        Route::delete('/shops/{team}/suspension', [ShopActionController::class, 'unsuspend'])->name('shops.unsuspend');

        // "Log in as" a shop member. The admin re-enters their password first.
        Route::middleware('password.confirm')->group(function () {
            Route::get('/shops/{team}/impersonate/{user}', [ImpersonationController::class, 'create'])->name('shops.impersonate');
            Route::post('/shops/{team}/impersonate/{user}', [ImpersonationController::class, 'store'])->name('shops.impersonate.store');
        });
    });
});

// Ends a "log in as" session. The session belongs to the user being viewed,
// so this only needs a login, not admin rights.
Route::post('/impersonation/stop', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonation.stop');

// Invitation links from emails. Outside the "team" group on purpose: someone
// with no shop yet, or only a suspended one, must still be able to join.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');
});

// Your own data and shops. Everyone with an account can open this page, even
// with no shop, a suspended one or an unverified email ("team:optional"), so
// nobody is stuck with an account they can't close. With no current team,
// queries aren't team-filtered: only read what belongs to the user here.
Route::middleware(['auth', 'team:optional'])->group(function () {
    Route::get('/settings/privacy', [PrivacyController::class, 'show'])->name('settings.privacy');
    Route::post('/settings/privacy/download', [PrivacyController::class, 'download'])->middleware('throttle:privacy')->name('privacy.download');
    Route::delete('/settings/privacy/account', [PrivacyController::class, 'destroyAccount'])->middleware('throttle:privacy')->name('privacy.account.destroy');
    Route::post('/shops', [PrivacyController::class, 'storeShop'])->middleware('verified')->name('shops.store');

    // {team} can be any shop the user belongs to, not just the current one.
    Route::middleware(['verified', 'throttle:privacy'])->group(function () {
        Route::post('/shops/{team}/leave', [ShopMembershipController::class, 'leave'])->name('shops.leave');
        Route::post('/shops/{team}/transfer', [ShopMembershipController::class, 'transfer'])->name('shops.transfer');
        Route::delete('/shops/{team}', [ShopMembershipController::class, 'destroy'])->name('shops.destroy');
    });
});

// Signed-in, verified members of a team. What each person may do on these
// pages is decided by policies, from their role in the current team.
Route::middleware(['auth', 'verified', 'team'])->group(function () {
    Route::get('/settings/profile', [SettingsController::class, 'profile'])->name('settings.profile');
    Route::get('/settings/sessions', [SettingsController::class, 'sessions'])->name('settings.sessions');
    Route::delete('/settings/sessions', [SettingsController::class, 'logoutOtherSessions'])->name('settings.sessions.destroy');
    Route::get('/settings/tokens', [SettingsController::class, 'tokens'])->name('settings.tokens');
    Route::post('/settings/tokens', [SettingsController::class, 'storeToken'])->name('settings.tokens.store');
    Route::delete('/settings/tokens/{tokenId}', [SettingsController::class, 'destroyToken'])->whereNumber('tokenId')->name('settings.tokens.destroy');

    // The current team: members, roles and invitations.
    Route::get('/team', [TeamController::class, 'show'])->name('team.show');
    Route::put('/team', [TeamController::class, 'update'])->name('team.update');
    Route::put('/team/plan', [TeamController::class, 'updatePlan'])->name('team.plan.update');
    Route::post('/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:invitations')->name('team.invitations.store');
    Route::delete('/team/invitations/{invitation}', [TeamController::class, 'cancelInvitation'])->name('team.invitations.destroy');
    Route::patch('/team/members/{member}', [TeamController::class, 'updateMember'])->name('team.members.update');
    Route::delete('/team/members/{member}', [TeamController::class, 'removeMember'])->name('team.members.destroy');
    Route::post('/teams/{team}/switch', [TeamController::class, 'switch'])->name('teams.switch');

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    Route::get('/exports/{fileId}', [ExportController::class, 'download'])->whereUuid('fileId')->name('exports.download');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{id}', [NotificationController::class, 'show'])->whereUuid('id')->name('notifications.show');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/onboarding/dismiss', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
    Route::get('/search', SearchController::class)->middleware('throttle:60,1')->name('search');

    // Declared before the resource routes so "bulk", "export" and "trash" are not mistaken for a product id.
    Route::delete('/products/bulk', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
    Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('/products/trash', [ProductController::class, 'trash'])->name('products.trash');
    Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import.store');
    Route::get('/products/import/template', [ProductController::class, 'importTemplate'])->name('products.import.template');

    // withTrashed() lets route model binding find soft-deleted products.
    Route::patch('/products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->name('products.restore');
    Route::delete('/products/{product}/force', [ProductController::class, 'forceDestroy'])->withTrashed()->name('products.force-destroy');

    Route::post('/products/{product}/stock', [ProductController::class, 'adjustStock'])->name('products.adjust-stock');
    Route::resource('products', ProductController::class);

    Route::resource('categories', CategoryController::class)->except('show');
});
