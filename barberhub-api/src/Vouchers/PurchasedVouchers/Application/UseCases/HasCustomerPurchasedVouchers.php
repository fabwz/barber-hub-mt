<?php

declare(strict_types=1);

namespace Src\Vouchers\PurchasedVouchers\Application\UseCases;

use Src\Shared\Domain\ValueObjects\PageRequest;
use Src\Vouchers\PurchasedVouchers\Application\Contracts\CustomerMemberships;
use Src\Vouchers\PurchasedVouchers\Domain\Contracts\PurchasedVoucherRepository;
use Src\Vouchers\PurchasedVouchers\Domain\ValueObjects\CustomerMembershipId;

final readonly class HasCustomerPurchasedVouchers
{
    /** Receive the repository and the port that finds the customer role of a person. */
    public function __construct(private PurchasedVoucherRepository $vouchers, private CustomerMemberships $customers) {}

    /**
     * Whether the person has bought any voucher (paid) in the current barbershop (PL-09). It reads one row of the listing of their own vouchers and
     * creates nothing; a person without a customer role has none.
     */
    public function execute(string $userId): bool
    {
        $membershipId = $this->customers->find($userId);

        return $membershipId !== null
            && $this->vouchers->pageOfCustomer(new CustomerMembershipId($membershipId), new PageRequest(1, 1))->total > 0;
    }
}
