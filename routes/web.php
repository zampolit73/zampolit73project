<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Admin\TelegramBindingController as AdminTelegramBindingController;
use App\Http\Controllers\Admin\TelegramReaderController as AdminTelegramReaderController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\CioPresentationController;
use App\Http\Controllers\KommersantRankingController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\VacancySourceController;
use App\Http\Controllers\SalesProspectController;
use App\Http\Controllers\CompanyResearchController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::get('/', fn () => Inertia::render('Home'))->name('home');

Route::middleware('auth')->group(function () {
    Route::patch('/appearance/personal', [\App\Http\Controllers\PersonalAppearanceController::class, 'update'])->name('appearance.personal');
    Route::get('/projects', fn () => Inertia::render('Projects'))->name('projects');
    Route::get('/projects/bmp-to-mip', fn () => Inertia::render('BmpToMip'))->name('projects.bmp-to-mip');
    Route::get('/projects/cio-presentations', [CioPresentationController::class, 'index'])
        ->name('projects.cio-presentations');
    Route::get('/projects/kommersant-ranking', [KommersantRankingController::class, 'index'])
        ->name('projects.kommersant-ranking');
    // Research and JSON import are available to authenticated sales managers.
    Route::get('/projects/irlix-sales/research', [CompanyResearchController::class, 'index'])
        ->name('projects.irlix-sales.research');
    Route::post('/projects/irlix-sales/research/import', [CompanyResearchController::class, 'store'])
        ->middleware('throttle:10,1')->name('projects.irlix-sales.research.import');
    Route::delete('/projects/irlix-sales/research/imports/{researchImport}', [CompanyResearchController::class, 'destroy'])
        ->middleware('throttle:10,1')->name('projects.irlix-sales.research.destroy');
    Route::post('/projects/irlix-sales/research/import-archive', [CompanyResearchController::class, 'importArchive'])
        ->middleware('throttle:5,1')->name('projects.irlix-sales.research.import-archive');
    Route::get('/projects/irlix-sales/research/analyst-kit', [CompanyResearchController::class, 'analystKit'])
        ->name('projects.irlix-sales.research.analyst-kit');
    Route::post('/projects/irlix-sales/research/repair', [CompanyResearchController::class, 'repair'])
        ->middleware('throttle:10,1')->name('projects.irlix-sales.research.repair');

    Route::middleware(EnsureUserIsAdmin::class)->group(function () {
        Route::get('/projects/irlix-sales', [SalesProspectController::class, 'index'])
            ->name('projects.irlix-sales');
        Route::post('/projects/irlix-sales/prospects', [SalesProspectController::class, 'store'])
            ->name('projects.irlix-sales.prospects.store');
        Route::patch('/projects/irlix-sales/prospects/{prospect}', [SalesProspectController::class, 'update'])
            ->name('projects.irlix-sales.prospects.update');
        Route::post('/projects/irlix-sales/import-candidate/{candidate}', [SalesProspectController::class, 'importCandidate'])
            ->name('projects.irlix-sales.import-candidate');
    });
    Route::get('/projects/vacancy-source', [VacancySourceController::class, 'index'])
        ->name('projects.vacancy-source');
    Route::post('/projects/vacancy-source/investigations', [VacancySourceController::class, 'store'])
        ->name('projects.vacancy-source.investigations.store');
    Route::get('/projects/vacancy-source/investigations/{investigation}/status', [VacancySourceController::class, 'status'])
        ->name('projects.vacancy-source.investigations.status');
    Route::post('/projects/vacancy-source/investigations/{investigation}/cancel', [VacancySourceController::class, 'cancel'])
        ->name('projects.vacancy-source.investigations.cancel');
    Route::patch('/projects/kommersant-ranking/managers/{manager}', [KommersantRankingController::class, 'updateManager'])
        ->name('projects.kommersant-ranking.managers.update');
    Route::patch('/projects/kommersant-ranking/candidates/{candidate}', [KommersantRankingController::class, 'updateCandidate'])
        ->name('projects.kommersant-ranking.candidates.update');

    Route::prefix('/projects/cio-presentations')->group(function () {
        Route::post('/sources', [CioPresentationController::class, 'storeSource'])->name('projects.cio-presentations.sources.store');
        Route::post('/sources/{source}/scan', [CioPresentationController::class, 'scanSource'])->name('projects.cio-presentations.sources.scan');
        Route::post('/presentations', [CioPresentationController::class, 'storePresentation'])->name('projects.cio-presentations.presentations.store');
        Route::delete('/presentations', [CioPresentationController::class, 'clearPresentations'])->name('projects.cio-presentations.presentations.clear');
        Route::patch('/presentations/{presentation}', [CioPresentationController::class, 'updatePresentation'])->name('projects.cio-presentations.presentations.update');
    });

    Route::middleware(EnsureUserIsAdmin::class)->group(function () {
        Route::get('/design-system', fn () => Inertia::render('DesignSystem'))->name('design-system');
        Route::get('/tests', fn () => Inertia::render('Tests'))->name('tests');
        Route::get('/admin/appearance', [\App\Http\Controllers\Admin\WorkspaceAppearanceController::class, 'index'])->name('admin.appearance');
        Route::patch('/admin/appearance/staff', [\App\Http\Controllers\Admin\WorkspaceAppearanceController::class, 'updateStaff'])->name('admin.appearance.staff');
        Route::patch('/admin/appearance/personal', [\App\Http\Controllers\Admin\WorkspaceAppearanceController::class, 'updatePersonal'])->name('admin.appearance.personal');
        Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users');
        Route::post('/admin/users', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::patch('/admin/users/{user}/greeting', [AdminUserController::class, 'updateGreeting'])->name('admin.users.greeting');
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
        Route::post('/admin/users/{user}/telegram-invite', [AdminTelegramBindingController::class, 'store'])
            ->name('admin.users.telegram-invite.store');
        Route::delete('/admin/users/{user}/telegram-binding', [AdminTelegramBindingController::class, 'destroy'])
            ->name('admin.users.telegram-binding.destroy');

        Route::get('/admin/telegram-reader', [AdminTelegramReaderController::class, 'index'])
            ->name('admin.telegram-reader');
        Route::post('/admin/telegram-reader/request-qr', [AdminTelegramReaderController::class, 'requestQrLogin'])
            ->name('admin.telegram-reader.request-qr');
        Route::post('/admin/telegram-reader/request-code', [AdminTelegramReaderController::class, 'requestCode'])
            ->name('admin.telegram-reader.request-code');
        Route::post('/admin/telegram-reader/submit-code', [AdminTelegramReaderController::class, 'submitCode'])
            ->name('admin.telegram-reader.submit-code');
        Route::post('/admin/telegram-reader/submit-password', [AdminTelegramReaderController::class, 'submitPassword'])
            ->name('admin.telegram-reader.submit-password');
        Route::post('/admin/telegram-reader/select-folder', [AdminTelegramReaderController::class, 'selectFolder'])
            ->name('admin.telegram-reader.select-folder');
        Route::post('/admin/telegram-reader/sync', [AdminTelegramReaderController::class, 'syncNow'])
            ->name('admin.telegram-reader.sync');

    });

    Route::get('/push/config', [PushSubscriptionController::class, 'config'])->name('push.config');
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
    Route::post('/push/test', [PushSubscriptionController::class, 'test'])->name('push.test');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
    Route::post('/logout', LogoutController::class)->name('logout');
});

// Sales Hub: only admins and explicitly authorized managers.
Route::prefix('/projects/sales-hub')->middleware(['auth',\App\Http\Middleware\EnsureSalesHubAccess::class,\App\Http\Middleware\PrivateResponses::class])->group(function(){
 Route::get('/',[\App\Http\Controllers\HubController::class,'index']);
 Route::get('/leads/{id}',[\App\Http\Controllers\HubController::class,'show'])->whereNumber('id');
 Route::patch('/leads/{id}',[\App\Http\Controllers\HubController::class,'update'])->whereNumber('id');
 Route::patch('/leads/{id}/owner',[\App\Http\Controllers\HubController::class,'assign'])->whereNumber('id');
 Route::patch('/leads/{id}/identity',[\App\Http\Controllers\HubController::class,'identity'])->whereNumber('id');
 Route::post('/leads',[\App\Http\Controllers\HubController::class,'store']);
 Route::get('/companies',[\App\Http\Controllers\CompanyController::class,'index']);
 Route::get('/analytics',[\App\Http\Controllers\HubController::class,'analytics']);
 Route::middleware(EnsureUserIsAdmin::class)->group(function(){
  Route::patch('/companies/{id}',[\App\Http\Controllers\CompanyController::class,'update'])->whereNumber('id');
  Route::get('/export',[\App\Http\Controllers\HubController::class,'export']);
  Route::get('/import',[\App\Http\Controllers\SalesHubImportController::class,'index']);
  Route::post('/import/preview',[\App\Http\Controllers\SalesHubImportController::class,'preview'])->middleware('throttle:8,1');
  Route::post('/import/commit',[\App\Http\Controllers\SalesHubImportController::class,'commit'])->middleware('throttle:4,1');
  Route::get('/access',[\App\Http\Controllers\SalesHubAccessController::class,'index']);
  Route::post('/access',[\App\Http\Controllers\SalesHubAccessController::class,'update']);
 });
});


// Family catalog: independent family credentials, no public catalog assets.
Route::get('/pervaya-poezdka', [\App\Http\Controllers\FirstTripController::class, 'show'])
    ->middleware('throttle:30,1,first-trip-view')->name('first-trip.show');
Route::post('/pervaya-poezdka/login', [\App\Http\Controllers\FirstTripController::class, 'login'])
    ->middleware('throttle:8,1,first-trip-login')->name('first-trip.login');
Route::post('/pervaya-poezdka/logout', [\App\Http\Controllers\FirstTripController::class, 'logout'])
    ->name('first-trip.logout');
Route::get('/pervaya-poezdka/family-state', [\App\Http\Controllers\FirstTripController::class, 'familyState'])
    ->middleware('throttle:30,1,first-trip-sync-read')->name('first-trip.family-state');
Route::post('/pervaya-poezdka/family-state', [\App\Http\Controllers\FirstTripController::class, 'saveFamilyState'])
    ->middleware('throttle:15,1,first-trip-sync-write')->name('first-trip.family-save');
Route::get('/pervaya-poezdka/update', [\App\Http\Controllers\FirstTripController::class, 'familyUpdateForm'])
    ->middleware('throttle:20,1,first-trip-update-view')->name('first-trip.family-update');
Route::post('/pervaya-poezdka/update', [\App\Http\Controllers\FirstTripController::class, 'familyUpdate'])
    ->middleware('throttle:5,1,first-trip-update-save')->name('first-trip.family-update-save');
Route::get('/pervaya-poezdka/recovery', [\App\Http\Controllers\FirstTripController::class, 'recoveryForm'])
    ->middleware('throttle:20,1,first-trip-recovery-view')->name('first-trip.recovery');
Route::post('/pervaya-poezdka/recovery', [\App\Http\Controllers\FirstTripController::class, 'recover'])
    ->middleware('throttle:5,1,first-trip-recover')->name('first-trip.recover');
Route::middleware(['auth', \App\Http\Middleware\EnsureUserIsAdmin::class])->group(function () {
    Route::get('/admin/pervaya-poezdka', [\App\Http\Controllers\FirstTripController::class, 'setup'])
        ->name('first-trip.setup');
    Route::post('/admin/pervaya-poezdka', [\App\Http\Controllers\FirstTripController::class, 'install'])
        ->middleware('throttle:5,1,first-trip-install')->name('first-trip.install');
    Route::post('/admin/pervaya-poezdka/password', [\App\Http\Controllers\FirstTripController::class, 'changePassword'])
        ->middleware('throttle:5,1,first-trip-password')->name('first-trip.password');
});
