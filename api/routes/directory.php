<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\AdminCallController;
use App\Http\Controllers\Api\V1\Admin\AdminCallGuideController;
use App\Http\Controllers\Api\V1\Admin\AdminListingController;
use App\Http\Controllers\Api\V1\Admin\AdminListingRequestController;
use App\Http\Controllers\Api\V1\Admin\AdminVisitorFiltersController;
use App\Http\Controllers\Api\V1\Directory\DirectoryController;
use App\Http\Controllers\Api\V1\Directory\InvestorDirectoryController;
use App\Http\Controllers\Api\V1\Directory\InvestorHomeController;
use App\Http\Controllers\Api\V1\Directory\ListingFileController;
use App\Http\Controllers\Api\V1\Directory\ListingRequestController;
use App\Http\Controllers\Api\V1\Directory\NetworkController;
use App\Http\Controllers\Api\V1\Directory\OptionsController;
use App\Http\Controllers\Api\V1\Directory\WorkspaceController;
use App\Http\Controllers\Api\V1\Directory\WorkspaceFileController;
use App\Http\Controllers\Api\V1\Directory\WorkspaceRequestController;
use Illuminate\Support\Facades\Route;

/*
| Impact directory — startups, impact opportunities, investor requests. Loaded inside the v1 group of routes/api.php.
| The public part answers visitors and members at the same address: every field is filtered by ListingPresenter.
*/

Route::prefix('directory')->name('directory.')->group(function (): void {
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('options', OptionsController::class)->name('options');
        Route::get('home', [DirectoryController::class, 'home'])->name('home');
        Route::get('files/{document}', [ListingFileController::class, 'stream'])->middleware('signed')->name('files.stream');
        Route::whereIn('kind', ['startups', 'opportunities'])->group(function (): void {
            Route::get('{kind}', [DirectoryController::class, 'index'])->name('index');
            Route::get('{kind}/summary', [DirectoryController::class, 'summary'])->name('summary');
            Route::get('{kind}/facets', [DirectoryController::class, 'facets'])->name('facets');
            Route::get('{kind}/{slug}', [DirectoryController::class, 'show'])->name('show');
            Route::get('{kind}/{slug}/tabs/{tab}', [DirectoryController::class, 'tab'])->whereIn('tab', DirectoryController::TABS)->name('tab');
            Route::get('{kind}/{slug}/slots', [DirectoryController::class, 'slots'])->name('slots');
            Route::post('{kind}/{slug}/view', [DirectoryController::class, 'view'])->name('view');
        });
    });

    // Any signed-in account.
    Route::middleware(['auth:sanctum', '2fa', 'verified.full'])->group(function (): void {
        Route::put('subscriptions', [InvestorDirectoryController::class, 'subscribe'])->name('subscriptions');
        Route::put('listings/{listing}/bookmark', [InvestorDirectoryController::class, 'bookmark'])->name('bookmark');
        Route::delete('listings/{listing}/bookmark', [InvestorDirectoryController::class, 'unbookmark'])->name('unbookmark');

        Route::middleware('member.approved')->group(function (): void {
            Route::post('listings/{listing}/dismiss', [InvestorDirectoryController::class, 'dismiss'])->name('dismiss');
            Route::delete('listings/{listing}/dismiss', [InvestorDirectoryController::class, 'undismiss'])->name('undismiss');
            Route::get('listings/{listing}/note', [InvestorDirectoryController::class, 'note'])->name('note.show');
            Route::put('listings/{listing}/note', [InvestorDirectoryController::class, 'saveNote'])->name('note.update');
            Route::post('listings/{listing}/requests', [ListingRequestController::class, 'store'])->name('requests.store');
            Route::post('listings/{listing}/documents/{document}/session', [ListingFileController::class, 'openDocument'])->middleware('throttle:downloads')->name('documents.session');
            Route::post('shares/{share}/session', [ListingFileController::class, 'openShare'])->middleware('throttle:downloads')->name('shares.session');
            Route::post('shares/{share}/pages', [ListingFileController::class, 'trackPages'])->name('shares.pages');
        });
    });
});

Route::middleware(['auth:sanctum', '2fa', 'verified.full'])->group(function (): void {
    // ------------------------------------------------------------------ investor workspace
    Route::prefix('investor')->name('investor.')->group(function (): void {
        Route::get('home', [InvestorHomeController::class, 'show'])->name('home');
        Route::post('directory/match-count', [InvestorDirectoryController::class, 'matchCount'])->name('directory.match-count');

        Route::middleware('member.approved')->group(function (): void {
            Route::get('impact', [InvestorHomeController::class, 'impact'])->name('impact');
            Route::get('directory/settings', [InvestorHomeController::class, 'settings'])->name('directory.settings');
            Route::put('directory/settings', [InvestorHomeController::class, 'updateSettings'])->name('directory.settings.update');
            Route::get('directory/saved', [InvestorDirectoryController::class, 'saved'])->name('directory.saved');
            Route::get('directory/matches', [InvestorDirectoryController::class, 'matches'])->name('directory.matches');
            Route::delete('directory/dismissed', [InvestorDirectoryController::class, 'restoreDismissed'])->name('directory.dismissed.restore');

            Route::prefix('directory/requests')->name('directory.requests.')->group(function (): void {
                Route::get('/', [ListingRequestController::class, 'index'])->name('index');
                Route::get('{listingRequest}', [ListingRequestController::class, 'show'])->name('show');
                Route::post('{listingRequest}/cancel', [ListingRequestController::class, 'cancel'])->name('cancel');
                Route::post('{listingRequest}/propose', [ListingRequestController::class, 'propose'])->name('propose');
                Route::post('{listingRequest}/confirm', [ListingRequestController::class, 'confirm'])->name('confirm');
                Route::post('{listingRequest}/feedback', [ListingRequestController::class, 'feedback'])->name('feedback');
                Route::post('{listingRequest}/no-show', [ListingRequestController::class, 'noShow'])->name('no-show');
                Route::post('{listingRequest}/follow-up', [ListingRequestController::class, 'followUp'])->name('follow-up');
            });

            Route::prefix('network')->name('network.')->group(function (): void {
                Route::get('members', [NetworkController::class, 'members'])->name('members');
                Route::get('events', [NetworkController::class, 'events'])->name('events');
                Route::get('introductions', [NetworkController::class, 'introductions'])->name('introductions');
                Route::post('introductions', [NetworkController::class, 'introduce'])->middleware('throttle:messages')->name('introduce');
            });
        });
    });

    // ------------------------------------------------------------------ startup / opportunity owner workspace
    Route::prefix('me')->name('workspace.')->group(function (): void {
        Route::get('listings', [WorkspaceController::class, 'index'])->name('index');
        Route::post('listings', [WorkspaceController::class, 'store'])->name('store');
        Route::prefix('listings/{listing}')->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'show'])->name('show');
            Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
            Route::put('sections/{section}', [WorkspaceController::class, 'saveSection'])->name('section');
            Route::put('visibility', [WorkspaceController::class, 'saveVisibility'])->name('visibility');
            Route::post('submit', [WorkspaceController::class, 'submit'])->name('submit');
            Route::post('close-round', [WorkspaceController::class, 'closeRound'])->name('close-round');
            Route::post('confirm-data', [WorkspaceController::class, 'confirmData'])->name('confirm-data');
            Route::post('images', [WorkspaceController::class, 'image'])->middleware('throttle:uploads')->name('images');
            Route::get('preview', [WorkspaceController::class, 'preview'])->name('preview');
            Route::get('insights', [WorkspaceController::class, 'insights'])->name('insights');
            Route::get('availability', [WorkspaceController::class, 'availability'])->name('availability');
            Route::put('availability', [WorkspaceController::class, 'saveAvailability'])->name('availability.update');
            Route::get('requests', [WorkspaceRequestController::class, 'index'])->name('requests');
            Route::post('requests/bulk', [WorkspaceRequestController::class, 'bulk'])->name('requests.bulk');
            Route::get('documents', [WorkspaceFileController::class, 'documents'])->name('documents');
            Route::post('documents', [WorkspaceFileController::class, 'upload'])->middleware('throttle:uploads')->name('documents.store');
            Route::patch('documents/{document}', [WorkspaceFileController::class, 'updateDocument'])->name('documents.update');
            Route::delete('documents/{document}', [WorkspaceFileController::class, 'deleteDocument'])->name('documents.delete');
            Route::get('updates', [WorkspaceFileController::class, 'updates'])->name('updates');
            Route::post('updates', [WorkspaceFileController::class, 'storeUpdate'])->name('updates.store');
            Route::put('updates/{update}', [WorkspaceFileController::class, 'editUpdate'])->withoutScopedBindings()->name('updates.update');
            Route::delete('updates/{update}', [WorkspaceFileController::class, 'deleteUpdate'])->withoutScopedBindings()->name('updates.delete');
        });
        Route::prefix('listing-requests/{listingRequest}')->name('requests.')->group(function (): void {
            Route::get('/', [WorkspaceRequestController::class, 'show'])->name('show');
            foreach (['accept', 'decline', 'propose', 'confirm', 'cancel', 'feedback'] as $action) {
                Route::post($action, [WorkspaceRequestController::class, $action])->name($action);
            }
            Route::post('no-show', [WorkspaceRequestController::class, 'noShow'])->name('no-show');
        });
        Route::post('document-shares/{share}/revoke', [WorkspaceFileController::class, 'revokeShare'])->name('shares.revoke');
        Route::post('document-shares/{share}/renew', [WorkspaceFileController::class, 'renewShare'])->name('shares.renew');
    });
});

// ---------------------------------------------------------------------- council
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'verified.full', '2fa.enforced', 'staff'])->group(function (): void {
    Route::get('listings', [AdminListingController::class, 'index'])->name('listings.index');
    Route::post('listings', [AdminListingController::class, 'store'])->name('listings.store');
    Route::get('listings/candidates', [AdminListingController::class, 'candidates'])->name('listings.candidates');
    Route::get('listings/{listing}', [AdminListingController::class, 'show'])->name('listings.show');
    Route::patch('listings/{listing}', [AdminListingController::class, 'update'])->name('listings.update');
    Route::get('listings/{listing}/preview', [AdminListingController::class, 'preview'])->name('listings.preview');
    Route::put('listings/{listing}/sections/{section}', [AdminListingController::class, 'saveSection'])->name('listings.section');
    Route::post('listings/{listing}/images', [AdminListingController::class, 'image'])->name('listings.images');
    Route::post('listings/{listing}/publish', [AdminListingController::class, 'publish'])->name('listings.publish');
    Route::post('listings/{listing}/request-changes', [AdminListingController::class, 'requestChanges'])->name('listings.request-changes');
    Route::post('listings/{listing}/updates', [AdminListingController::class, 'storeUpdate'])->name('listings.updates.store');
    Route::get('listing-updates', [AdminListingController::class, 'updates'])->name('listing-updates.index');
    Route::post('listing-updates/{update}/review', [AdminListingController::class, 'reviewUpdate'])->name('listing-updates.review');

    Route::get('listing-requests', [AdminListingRequestController::class, 'index'])->name('listing-requests.index');
    Route::get('listing-requests/{listingRequest}', [AdminListingRequestController::class, 'show'])->name('listing-requests.show');
    Route::post('listing-requests/{listingRequest}/approve', [AdminListingRequestController::class, 'approve'])->name('listing-requests.approve');
    Route::post('listing-requests/{listingRequest}/reject', [AdminListingRequestController::class, 'reject'])->name('listing-requests.reject');
    Route::get('introductions', [AdminListingRequestController::class, 'introductions'])->name('introductions.index');
    Route::patch('introductions/{introduction}', [AdminListingRequestController::class, 'updateIntroduction'])->name('introductions.update');
    Route::patch('memberships/{membership}/tier', [AdminListingRequestController::class, 'tier'])->name('memberships.tier');

    Route::middleware('can:settings.manage')->group(function (): void {
        Route::get('visitor-filters', [AdminVisitorFiltersController::class, 'show'])->name('visitor-filters.show');
        Route::put('visitor-filters', [AdminVisitorFiltersController::class, 'update'])->name('visitor-filters.update');
    });
});

// ---------------------------------------------------------------------- call desk (CALL)
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'verified.full', '2fa.enforced', 'staff', 'can:calls.manage'])->group(function (): void {
    Route::prefix('calls')->name('calls.')->group(function (): void {
        Route::get('/', [AdminCallController::class, 'index'])->name('index');
        Route::post('/', [AdminCallController::class, 'store'])->name('store');
        Route::get('investors', [AdminCallController::class, 'investors'])->name('investors');
        Route::post('import', [AdminCallController::class, 'import'])->middleware('throttle:uploads')->name('import');
        Route::get('template.xlsx', [AdminCallController::class, 'template'])->middleware('throttle:downloads')->name('template');
        Route::get('export.xlsx', [AdminCallController::class, 'export'])->middleware('throttle:downloads')->name('export');
        Route::prefix('{lead}')->whereUuid('lead')->withoutScopedBindings()->group(function (): void {
            Route::get('/', [AdminCallController::class, 'show'])->name('show');
            Route::patch('/', [AdminCallController::class, 'update'])->name('update');
            Route::delete('/', [AdminCallController::class, 'destroy'])->name('destroy');
            Route::put('fields', [AdminCallController::class, 'updateFields'])->name('fields');
            Route::put('mark', [AdminCallController::class, 'mark'])->name('mark');
            Route::post('attempts', [AdminCallController::class, 'attempt'])->name('attempts.store');
            Route::delete('attempts/{attempt}', [AdminCallController::class, 'undoAttempt'])->whereNumber('attempt')->name('attempts.destroy');
        });
    });
    Route::prefix('call-guide')->name('call-guide.')->middleware('can:settings.manage')->group(function (): void {
        Route::get('/', [AdminCallGuideController::class, 'show'])->name('show');
        Route::put('/', [AdminCallGuideController::class, 'update'])->name('update');
        Route::post('restore', [AdminCallGuideController::class, 'restore'])->name('restore');
    });
});
