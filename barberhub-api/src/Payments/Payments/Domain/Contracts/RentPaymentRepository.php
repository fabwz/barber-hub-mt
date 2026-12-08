<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\Contracts;

use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\ActivePaymentExistsException;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;

interface RentPaymentRepository
{
    /** Generate the identity for a new rent payment. */
    public function nextId(): RentPaymentId;

    /**
     * Persist a new rent payment with its installments, or the changes of an existing one.
     *
     * @throws ActivePaymentExistsException When the barbershop already has a rent payment pending.
     */
    public function save(RentPayment $payment): void;

    /** Find a rent payment among those of the current barbershop. */
    public function find(RentPaymentId $id): ?RentPayment;

    /** Find a rent payment among those of the current barbershop and lock its row until the transaction ends, so two settlements of it run in turn. */
    public function findForUpdate(RentPaymentId $id): ?RentPayment;

    /** Find the rent payment of the current barbershop that is still pending and lock its row until the transaction ends: the one a repeated press of the pay button must reuse or expire. */
    public function findPending(): ?RentPayment;
}
