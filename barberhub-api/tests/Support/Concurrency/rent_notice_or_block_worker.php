<?php

declare(strict_types=1);

/*
 * One contender of the race between the notice that pays the rent and the daily task that blocks for unpaid rent, over its own connection, with
 * the real use cases, as the requests and the scheduler run them. Prints a JSON with the outcome.
 * Arguments: gate, "notice" or "block", then for "notice": provider reference, event identifier, now; for "block": now.
 */

use Src\Catalog\RentInstallments\Application\UseCases\BlockOverdueBarbershops;
use Src\Payments\Payments\Application\Contracts\PaymentGatewayRegistry;
use Src\Payments\Payments\Application\DTOs\GatewayNotice;
use Src\Payments\Payments\Application\UseCases\ProcessGatewayNotice;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Tests\Support\Payments\ArrayPaymentGatewayRegistry;
use Tests\Support\Payments\SimulatedPaymentGateway;

[, $mode] = $arguments = require __DIR__.'/boot.php';

app()->instance(PaymentGatewayRegistry::class, new ArrayPaymentGatewayRegistry([
    'onvo' => new SimulatedPaymentGateway(PaymentProvider::Onvo, [PaymentMethod::Card]),
]));

try {
    if ($mode === 'notice') {
        [, , $reference, $eventId, $now] = $arguments;
        $outcome = app(ProcessGatewayNotice::class)->execute(
            new GatewayNotice(PaymentProvider::Onvo, $eventId, 'payment_intent.succeeded', $reference),
            new DateTimeImmutable($now),
        )->outcome;
    } else {
        [, , $now] = $arguments;
        $result = app(BlockOverdueBarbershops::class)->execute(new DateTimeImmutable($now));
        $outcome = $result->failedBarbershopIds === [] ? 'blocked:'.$result->blocked : 'failed';
    }
} catch (Throwable $exception) {
    $outcome = $exception::class.': '.$exception->getMessage();
}

echo json_encode(['outcome' => $outcome], JSON_THROW_ON_ERROR);
