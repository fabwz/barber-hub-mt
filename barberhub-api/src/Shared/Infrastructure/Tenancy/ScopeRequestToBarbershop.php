<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Tenancy;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Src\Shared\Domain\Contracts\BarbershopRoles;
use Src\Shared\Domain\Contracts\BlockedBarbershops;
use Src\Shared\Domain\Contracts\PlatformOperators;
use Src\Shared\Domain\Exceptions\BarbershopBlockedException;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BarbershopId;
use Src\Shared\Domain\ValueObjects\BlockedAccess;
use Src\Shared\Domain\ValueObjects\UserId;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ScopeRequestToBarbershop
{
    public const string FROM_MEMBERSHIP = 'member';

    public const string FROM_ROUTE = 'public';

    public const string FOR_CUSTOMER = 'customer';

    /**
     * Receive the transaction that reaches the rows of one barbershop, the port that tells the role of a person in it, the one that tells who is a
     * platform operator and the one that tells whether the barbershop is blocked for unpaid rent.
     */
    public function __construct(
        private BarbershopTransaction $transaction,
        private BarbershopRoles $roles,
        private PlatformOperators $operators,
        private BlockedBarbershops $blocked,
    ) {}

    /**
     * Run the request in one transaction scoped to the barbershop of the URL (RD-18). By default ("member") the person
     * must hold an active role in it, which is checked before the barbershop is set; without one, or when the barbershop
     * does not exist, the answer is the same 404 of a missing resource (UP-06, MT-03). "public" is for routes without a
     * session and sets the barbershop of the URL without checking anything. "customer" is the first exception of RD-18,
     * for the operations that create the first membership: a person without a role goes through (the operation creates
     * the membership in its own transaction, UP-09), a customer too, and an owner or collaborator of the barbershop is
     * refused with 403 (UP-07). The reads of the person's own data (my reservations, #57) use the same mode: without a
     * role the page is empty because the use case finds no customer role, and nothing is created. The AI proposal (RF-37) uses it too: it
     * creates nothing and the use case answers 404 itself when the barbershop does not exist. The platform operator has no membership
     * and never gets one (PL-01), so where a customer operation would create it they find nothing, like anyone without a role (404).
     *
     * The second argument is what the route lets through while the barbershop is blocked (`BlockedAccess`, RF-59, PL-08); a route that does not
     * say it is closed to everybody. The check comes after the role is known, so a person without a role keeps the 404 and learns nothing of the
     * block (UP-06), and before the role filter and the refusal of the owner or collaborator in a customer operation, so that a collaborator gets
     * `barberia-bloqueada` in any operation. A role the route lets through skips the read.
     */
    public function handle(Request $request, Closure $next, string $mode = self::FROM_MEMBERSHIP, string $access = BlockedAccess::Closed->value): Response
    {
        $barbershopId = $this->barbershopOf($request);
        $policy = BlockedAccess::tryFrom($access) ?? throw new InvalidArgumentException("Unknown access of a blocked barbershop: {$access}.");
        $role = match ($mode) {
            self::FROM_MEMBERSHIP => $this->roleOf($request, $barbershopId),
            self::FROM_ROUTE => null,
            self::FOR_CUSTOMER => $this->roleOfCustomer($request, $barbershopId),
            default => throw new InvalidArgumentException("Unknown mode of the barbershop: {$mode}."),
        };

        if (! $policy->allows($role) && $this->blocked->isBlocked($barbershopId)) {
            throw BarbershopBlockedException::create();
        }

        if ($mode === self::FOR_CUSTOMER && in_array($role, ['owner', 'collaborator'], true)) {
            throw new AccessDeniedHttpException;
        }

        $request->attributes->set(RequestBarbershopContext::BARBERSHOP_ATTRIBUTE, $barbershopId->value);
        $request->attributes->set(RequestBarbershopContext::ROLE_ATTRIBUTE, $role);

        try {
            return $this->transaction->run($barbershopId->value, fn (): Response => $next($request));
        } finally {
            $request->attributes->remove(RequestBarbershopContext::BARBERSHOP_ATTRIBUTE);
            $request->attributes->remove(RequestBarbershopContext::ROLE_ATTRIBUTE);
        }
    }

    /** Barbershop of the URL; an identifier that is not one is as missing as an unknown barbershop. */
    private function barbershopOf(Request $request): BarbershopId
    {
        $parameter = $request->route('barberia');

        try {
            return new BarbershopId(is_string($parameter) ? strtolower($parameter) : '');
        } catch (InvalidValueException) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Role of the authenticated person where a customer operation creates the membership: none yet or customer, or the owner or collaborator that
     * the caller refuses with 403 once the block has been checked (they cannot also be its customer, UP-07). An operator finds nothing (404).
     */
    private function roleOfCustomer(Request $request, BarbershopId $barbershopId): ?string
    {
        $user = $request->user() ?? throw new AuthenticationException;
        $userId = new UserId((string) $user->getAuthIdentifier());

        if ($this->operators->isOperator($userId)) {
            throw new NotFoundHttpException;
        }

        return $this->roles->roleOf($userId, $barbershopId);
    }

    /** Role of the authenticated person in the barbershop; a person without one finds nothing there. */
    private function roleOf(Request $request, BarbershopId $barbershopId): string
    {
        $user = $request->user() ?? throw new AuthenticationException;
        $userId = new UserId((string) $user->getAuthIdentifier());

        return $this->roles->roleOf($userId, $barbershopId) ?? throw new NotFoundHttpException;
    }
}
