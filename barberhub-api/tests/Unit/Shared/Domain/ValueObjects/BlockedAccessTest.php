<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Domain\ValueObjects;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Src\Shared\Domain\ValueObjects\BlockedAccess;

/** What each declaration of a route lets through while its barbershop is blocked (RF-59, PL-08, PL-09). */
final class BlockedAccessTest extends TestCase
{
    /**
     * @return array<string, array{BlockedAccess, string|null, bool}>
     */
    public static function cases(): array
    {
        return [
            'closed lets nobody through' => [BlockedAccess::Closed, 'owner', false],
            'closed, the customer' => [BlockedAccess::Closed, 'customer', false],
            'closed, the collaborator' => [BlockedAccess::Closed, 'collaborator', false],
            'closed, the public' => [BlockedAccess::Closed, null, false],
            'the rent is the owner’s' => [BlockedAccess::OwnerRent, 'owner', true],
            'the rent is not the collaborator’s' => [BlockedAccess::OwnerRent, 'collaborator', false],
            'the rent is not the customer’s' => [BlockedAccess::OwnerRent, 'customer', false],
            'the rent is not for the public' => [BlockedAccess::OwnerRent, null, false],
            'what is theirs is the customer’s' => [BlockedAccess::CustomerOwn, 'customer', true],
            'what is theirs is not the owner’s' => [BlockedAccess::CustomerOwn, 'owner', false],
            'what is theirs is not the collaborator’s' => [BlockedAccess::CustomerOwn, 'collaborator', false],
            'what is theirs is for a person without a role, who owns nothing and learns nothing' => [BlockedAccess::CustomerOwn, null, true],
            'always lets the public through' => [BlockedAccess::Always, null, true],
            'always lets the owner through' => [BlockedAccess::Always, 'owner', true],
        ];
    }

    #[DataProvider('cases')]
    public function test_each_declaration_lets_through_who_it_says(BlockedAccess $access, ?string $role, bool $allowed): void
    {
        $this->assertSame($allowed, $access->allows($role));
    }

    /** The names a route writes in its middleware are the values of the declarations. */
    public function test_the_declarations_have_stable_names(): void
    {
        $this->assertSame(['closed', 'owner-rent', 'customer-own', 'always'], array_map(fn (BlockedAccess $access): string => $access->value, BlockedAccess::cases()));
    }
}
