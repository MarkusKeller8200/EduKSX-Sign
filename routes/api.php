<?php

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\ProcessController;
use App\Http\Controllers\Api\RequestController;
use App\Http\Controllers\Api\SavedSignatureController;
use App\Http\Controllers\Api\SealController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

// API des angemeldeten Kontos unter /api/v1 (Middleware in bootstrap/app.php). Beschreibung: openapi/sign-v1.json

Route::pattern('id', '[0-9a-fA-F-]{36}');

Route::middleware('can:documents.read')->group(function (): void {
    Route::get('me/folders', [FolderController::class, 'index']);
    Route::get('me/folders/{id}', [FolderController::class, 'show']);
    Route::get('me/documents', [DocumentController::class, 'index']);
    Route::get('me/documents/{id}', [DocumentController::class, 'show']);
    Route::get('me/documents/{id}/content', [DocumentController::class, 'content']);
    Route::get('me/documents/{id}/versions', [DocumentController::class, 'versions']);
    Route::get('me/documents/{id}/annotations', [DocumentController::class, 'annotations']);
    Route::get('me/documents/{id}/word-content', [DocumentController::class, 'wordContent']);
});
Route::middleware('can:documents.write')->group(function (): void {
    Route::post('me/folders', [FolderController::class, 'store']);
    Route::patch('me/folders/{id}', [FolderController::class, 'update']);
    Route::delete('me/folders/{id}', [FolderController::class, 'destroy']);
    Route::post('me/documents/upload', [DocumentController::class, 'upload']);
    Route::patch('me/documents/{id}', [DocumentController::class, 'update']);
    Route::delete('me/documents/{id}', [DocumentController::class, 'destroy']);
    Route::post('me/documents/{id}/content', [DocumentController::class, 'replaceContent']);
    Route::post('me/documents/{id}/versions/{version}/restoration', [DocumentController::class, 'restore'])->whereNumber('version');
    Route::post('me/documents/{id}/copy', [DocumentController::class, 'copy']);
    Route::put('me/documents/{id}/annotations', [DocumentController::class, 'replaceAnnotations']);
    Route::put('me/documents/{id}/word-content', [DocumentController::class, 'saveWordContent']);
    Route::post('me/documents/{id}/pdfa-conversion', [DocumentController::class, 'convert']);
    Route::get('me/saved-signature', [SavedSignatureController::class, 'show']);
    Route::put('me/saved-signature', [SavedSignatureController::class, 'update']);
    Route::delete('me/saved-signature', [SavedSignatureController::class, 'destroy']);
});

Route::middleware('can:processes.read')->group(function (): void {
    Route::get('org/signature-processes', [ProcessController::class, 'index']);
    Route::get('org/signature-processes/{id}', [ProcessController::class, 'show']);
    Route::get('org/signature-processes/{id}/work', [ProcessController::class, 'work']);
    Route::get('org/signature-processes/{id}/protocol', [ProcessController::class, 'protocol']);
});
Route::middleware('can:processes.write')->group(function (): void {
    Route::get('org/people', [ProcessController::class, 'people']);
    Route::post('org/signature-processes', [ProcessController::class, 'store']);
    Route::patch('org/signature-processes/{id}', [ProcessController::class, 'update']);
    Route::delete('org/signature-processes/{id}', [ProcessController::class, 'destroy']);
    Route::post('org/signature-processes/{id}/placeholders', [ProcessController::class, 'placeholders']);
    Route::post('org/signature-processes/{id}/sending', [ProcessController::class, 'send']);
    Route::post('org/signature-processes/{id}/reminder', [ProcessController::class, 'remind']);
    Route::post('org/signature-processes/{id}/withdrawal', [ProcessController::class, 'withdraw']);
    Route::get('me/signing-preferences', [PreferenceController::class, 'show']);
    Route::put('me/signing-preferences', [PreferenceController::class, 'update']);
});

Route::middleware('can:requests.write')->group(function (): void {
    Route::get('me/signature-requests', [RequestController::class, 'index']);
    Route::get('me/signature-requests/{id}', [RequestController::class, 'show']);
    Route::get('me/signature-requests/{id}/content', [RequestController::class, 'content']);
    Route::post('me/signature-requests/{id}/signing', [RequestController::class, 'sign'])->middleware('throttle:sign-code');
    Route::post('me/signature-requests/{id}/verification-code', [RequestController::class, 'code'])->middleware('throttle:sign-code');
});

Route::post('org/seals', [SealController::class, 'store'])->middleware('can:seals.write');
Route::post('org/seals/verification', [SealController::class, 'verify'])->middleware('can:seals.verify');

Route::middleware('can:sync.write')->group(function (): void {
    Route::get('me/sync', [SyncController::class, 'show']);
    Route::put('me/sync', [SyncController::class, 'update']);
    Route::post('me/sync/run', [SyncController::class, 'run']);
    Route::post('me/sync/conflicts/{id}/resolution', [SyncController::class, 'resolve']);
});
