<?php

use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

// Andere Module mit Dienst-Token (Client Credentials bzw. Servicekonto), ohne Sitzung
Route::prefix('api/v1/org')->group(function (): void {
    Route::post('signature-processes/module-requests', [ModuleController::class, 'store'])->middleware('eduksx.service-token:sign:signature_processes.write');
    Route::get('signature-processes/module-requests/{id}', [ModuleController::class, 'show'])->middleware('eduksx.service-token:sign:signature_processes.read');
    Route::get('signature-processes/module-requests/{id}/result', [ModuleController::class, 'result'])->middleware('eduksx.service-token:sign:signature_processes.read');
    Route::post('signature-processes/module-requests/{id}/withdrawal', [ModuleController::class, 'withdraw'])->middleware('eduksx.service-token:sign:signature_processes.write');
    Route::post('seals/module-requests', [ModuleController::class, 'seal'])->middleware('eduksx.service-token:sign:seals.write');
});

// Signaturdienst: Token im Pfad, HMAC über den Rohtext
Route::post('webhooks/deepsign/{token}', WebhookController::class)->where('token', '[A-Za-z0-9]{1,128}');
