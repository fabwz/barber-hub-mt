<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\BarbershopController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\BarbershopDetailsController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\BarbershopDirectoryController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\BarbershopFeaturesController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\BarbershopImageController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\MyBarbershopController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\PaymentPolicyController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\PlatformBarbershopController;
use Src\Catalog\Barbershops\Infrastructure\Http\Controllers\PublicBarbershopController;

// The only way to register a barbershop: the platform operator, with no {barberia} because it does not exist yet (RF-01, PL-02).
Route::post('plataforma/barberias', [BarbershopController::class, 'store'])
    ->middleware(['auth:sanctum', 'platform.operator'])
    ->name('catalog.barbershops.store');

// The barbershops of the platform for the operator (RF-56, PL-03): all of them and the detail of one, with no {barberia} because the operator
// acts on the platform and not inside a barbershop. The detail names its barbershop {inquilino}, so no barbershop middleware reads it.
Route::get('plataforma/barberias', [PlatformBarbershopController::class, 'index'])
    ->middleware(['auth:sanctum', 'platform.operator'])
    ->name('catalog.barbershops.platform.index');

Route::get('plataforma/barberias/{inquilino}', [PlatformBarbershopController::class, 'show'])
    ->middleware(['auth:sanctum', 'platform.operator'])
    ->whereUuid('inquilino')
    ->name('catalog.barbershops.platform.show');

// The barbershops of the person: no {barberia}, because none is in course yet (RD-18, UP-08).
Route::get('mis-barberias', [MyBarbershopController::class, 'index'])
    ->middleware('auth:sanctum')
    ->name('catalog.barbershops.mine');

// Administration: only the owner of the barbershop. There is no public route.
Route::prefix('barberias/{barberia}/administracion/cobro')
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner'])
    ->name('catalog.barbershops.payment-policy.')
    ->controller(PaymentPolicyController::class)
    ->whereUuid('barberia')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'update')->name('update');
    });

// The switches of the vouchers and of the waitlist (RF-09): only its owner.
Route::prefix('barberias/{barberia}/administracion/funciones')
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner'])
    ->name('catalog.barbershops.features.')
    ->controller(BarbershopFeaturesController::class)
    ->whereUuid('barberia')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'update')->name('update');
    });

// The data of the barbershop (name, city, phone, address, contact email and social links): only its owner.
Route::prefix('barberias/{barberia}/administracion/negocio')
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner'])
    ->name('catalog.barbershops.details.')
    ->controller(BarbershopDetailsController::class)
    ->whereUuid('barberia')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'update')->name('update');
    });

// The logo and the banner (RF-46): only the owner. A multipart upload goes by POST and replaces the image that was there.
Route::prefix('barberias/{barberia}/administracion/imagenes')
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner'])
    ->name('catalog.barbershops.images.')
    ->controller(BarbershopImageController::class)
    ->whereUuid('barberia')
    ->group(function (): void {
        Route::post('logo', 'logo')->name('logo');
        Route::post('banner', 'banner')->name('banner');
    });

// Public: the link is how a customer reaches a barbershop before having any session (RD-18).
Route::get('enlaces/{enlace}', [PublicBarbershopController::class, 'show'])
    ->name('catalog.barbershops.show-by-link');

// Public: the barbershops that chose to appear, before any session and across barbershops, with only their public fields (RF-54).
Route::get('directorio', [BarbershopDirectoryController::class, 'index'])
    ->name('catalog.barbershops.directory');
