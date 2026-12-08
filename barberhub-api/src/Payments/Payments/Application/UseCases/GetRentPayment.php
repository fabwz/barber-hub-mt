<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\RentPaymentNotFoundException;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;

final readonly class GetRentPayment
{
    /** Receive the rent payment repository. */
    public function __construct(private RentPaymentRepository $payments) {}

    /**
     * The rent payment among those of the current barbershop, as it is stored. It asks nobody and changes nothing: only a verified notice of the
     * provider settles it (RF-59, PA-03), so the owner who waits for the confirmation reads this and never assumes it. One that does not exist or
     * belongs to another barbershop reads the same.
     *
     * @throws RentPaymentNotFoundException
     */
    public function execute(string $paymentId): RentPayment
    {
        return $this->payments->find(new RentPaymentId($paymentId)) ?? throw RentPaymentNotFoundException::create();
    }
}
