<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Catalog\RentInstallments\Infrastructure\Http\Controllers\OwnRentController;

// The window of the rent (RF-59, PL-06): only the owner, and also with the barbershop blocked, because it is what the block leaves open
// (PL-08). A collaborator and a customer are refused (403, or 409 `barberia-bloqueada` while it is blocked); a person without a role in the
// barbershop, the platform operator included, gets the usual 404 (UP-06).
Route::get('barberias/{barberia}/administracion/alquiler', [OwnRentController::class, 'show'])
    ->middleware(['auth:sanctum', 'barbershop:member,owner-rent', 'role:owner'])
    ->name('catalog.rent.show')
    ->whereUuid('barberia');
