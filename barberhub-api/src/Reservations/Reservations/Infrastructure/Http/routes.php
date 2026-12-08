<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Reservations\Reservations\Infrastructure\Http\Controllers\ReservationController;

// A customer books: the first reservation creates their role in the barbershop, so a person without one goes through (RD-18).
Route::post('barberias/{barberia}/reservas', [ReservationController::class, 'store'])
    ->middleware(['auth:sanctum', 'barbershop:customer,closed'])
    ->name('reservations.reservations.store')
    ->whereUuid('barberia');

// The owner registers a reservation for a person without an account (RF-12, UP-03). Only the owner: a collaborator or a customer gets 403 and
// a person without a role in the barbershop, the usual 404 (UP-06). The barbershop never comes from the body (RD-18).
Route::post('barberias/{barberia}/reservas/asistida', [ReservationController::class, 'storeAssisted'])
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner'])
    ->name('reservations.reservations.store-assisted')
    ->whereUuid('barberia');

// A customer asks for a proposal from a phrase (RF-37). Like booking, it is an exception of RD-18: a person without a role goes
// through and the owner or a collaborator of the barbershop gets 403. It creates nothing and calls an external provider, so each
// person may ask 10 times a minute; the limiter comes after the barbershop so a request refused there costs no turn. It is
// declared before the detail so that "propuesta" is never read as a reservation.
Route::post('barberias/{barberia}/reservas/propuesta', [ReservationController::class, 'propose'])
    ->middleware(['auth:sanctum', 'barbershop:customer,closed', 'throttle:reservation-proposals'])
    ->name('reservations.reservations.propose')
    ->whereUuid('barberia');

// A customer reads their own reservations: a person without a role gets an empty list, not a 404 (RD-18, CL-04). The
// owner or a collaborator of the barbershop is refused with 403 by the same mode.
Route::get('barberias/{barberia}/mis-reservas', [ReservationController::class, 'mine'])
    ->middleware(['auth:sanctum', 'barbershop:customer,customer-own'])
    ->name('reservations.reservations.mine')
    ->whereUuid('barberia');

// The owner reads those of every collaborator and a collaborator, those of their own agenda (CO-04, UP-06).
Route::get('barberias/{barberia}/reservas', [ReservationController::class, 'index'])
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner,collaborator'])
    ->name('reservations.reservations.index')
    ->whereUuid('barberia');

// One detail for the three roles, each with its own projection (RF-14, UP-02). The plain mode of the barbershop gives a
// person without a role the usual 404 (UP-06); the controller picks the projection by the role the middleware found.
Route::get('barberias/{barberia}/reservas/{reserva}', [ReservationController::class, 'show'])
    ->middleware(['auth:sanctum', 'barbershop:member,customer-own'])
    ->name('reservations.reservations.show')
    ->whereUuid(['barberia', 'reserva']);

// The customer cancels their own and the owner any of the barbershop (RF-16). The plain mode gives a person without a
// role the usual 404 (UP-06) and the role filter refuses a collaborator with 403; the controller picks the author by role.
Route::post('barberias/{barberia}/reservas/{reserva}/cancelacion', [ReservationController::class, 'cancel'])
    ->middleware(['auth:sanctum', 'barbershop:member,customer-own', 'role:owner,customer'])
    ->name('reservations.reservations.cancel')
    ->whereUuid(['barberia', 'reserva']);

// The customer reschedules their own and the owner any of the barbershop (RF-15), as the cancellation: the plain mode
// gives a person without a role the usual 404 (UP-06), the role filter refuses a collaborator with 403 and the controller
// tells the owner, who has no deadline, from the customer.
Route::patch('barberias/{barberia}/reservas/{reserva}', [ReservationController::class, 'reschedule'])
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner,customer'])
    ->name('reservations.reservations.reschedule')
    ->whereUuid(['barberia', 'reserva']);

// The collaborator closes the reservations of their own agenda and the owner any of the barbershop (RF-18, CO-05). The plain mode
// gives a person without a role the usual 404 (UP-06), the role filter refuses a customer with 403 and the use case gives a
// collaborator the 404 of a reservation that is not on their agenda.
Route::post('barberias/{barberia}/reservas/{reserva}/cierre', [ReservationController::class, 'close'])
    ->middleware(['auth:sanctum', 'barbershop:member,closed', 'role:owner,collaborator'])
    ->name('reservations.reservations.close')
    ->whereUuid(['barberia', 'reserva']);
