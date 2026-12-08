<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\BusinessRuleException;

final class RentNotPayableException extends BusinessRuleException
{
    /** Build the exception for a barbershop with no pending months: there is nothing to pay (PL-06). */
    public static function nothingPending(): self
    {
        return new self('payments.rent_nothing_pending');
    }

    /** It has no stable type of its own, so the API answers the generic conflict. */
    public function rule(): string
    {
        return 'conflicto';
    }
}
