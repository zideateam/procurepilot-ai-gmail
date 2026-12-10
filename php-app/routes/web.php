<?php

use App\Http\Controllers\GmailConnectionController;
use App\Http\Controllers\ProcurementBusinessController;
use App\Http\Controllers\ProcurementReviewController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/project-workflow', function () {
    $document = 'docs'.DIRECTORY_SEPARATOR.'ProcurePilot_AI_3_Interactive_Workflow.html';
    $workflow = base_path($document);

    if (! is_file($workflow)) {
        $workflow = dirname(base_path()).DIRECTORY_SEPARATOR.$document;
    }

    abort_unless(is_file($workflow), 404);

    return response()->file($workflow, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->name('project.workflow');

Route::get('/dashboard', [ProcurementReviewController::class, 'dashboard'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/procurement/inbox', [ProcurementReviewController::class, 'inbox'])->name('procurement.inbox');
    Route::get('/procurement/messages/{message}', [ProcurementReviewController::class, 'message'])->name('procurement.messages.show');
    Route::post('/procurement/messages/{message}/create-draft', [ProcurementReviewController::class, 'createDraftFromReview'])->name('procurement.messages.create-draft');
    Route::get('/procurement/requisitions', [ProcurementReviewController::class, 'requisitions'])->name('procurement.requisitions.index');
    Route::get('/procurement/requisitions/{requisition}', [ProcurementReviewController::class, 'requisition'])->name('procurement.requisitions.show');
    Route::post('/procurement/requisitions/{requisition}/submit', [ProcurementReviewController::class, 'submitDraft'])->name('procurement.requisitions.submit');
    Route::get('/procurement/approvals', [ProcurementReviewController::class, 'approvalInbox'])->name('procurement.approvals');
    Route::post('/procurement/approvals/{step}', [ProcurementReviewController::class, 'decide'])->name('procurement.approvals.decide');
    Route::prefix('internal/procurement')->controller(ProcurementBusinessController::class)->group(function () {
        Route::get('/suppliers', 'suppliers');
        Route::get('/budget', 'budget');
        Route::get('/duplicates', 'duplicates');
        Route::get('/price-variance', 'priceVariance');
        Route::post('/requisitions', 'create');
        Route::put('/requisitions/{requisition}', 'update');
        Route::post('/requisitions/{requisition}/submit', 'submit');
        Route::get('/requisitions/{requisition}/approval-status', 'approvalStatus');
    });
    Route::get('/settings/gmail', [GmailConnectionController::class, 'show'])->name('gmail.settings');
    Route::get('/gmail/connect', [GmailConnectionController::class, 'connect'])->name('gmail.connect');
    Route::get('/gmail/callback', [GmailConnectionController::class, 'callback'])->name('gmail.callback');
    Route::post('/gmail/disconnect', [GmailConnectionController::class, 'disconnect'])->name('gmail.disconnect');
    Route::post('/gmail/sync-now', [GmailConnectionController::class, 'syncNow'])->middleware('throttle:6,1')->name('gmail.sync-now');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
