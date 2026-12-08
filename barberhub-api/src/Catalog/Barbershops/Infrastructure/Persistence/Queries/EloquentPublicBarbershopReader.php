<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Persistence\Queries;

use Src\Catalog\Barbershops\Application\Contracts\PublicBarbershopReader;
use Src\Catalog\Barbershops\Application\DTOs\PublicBarbershop;
use Src\Catalog\Barbershops\Domain\ValueObjects\PublicLink;
use Src\Catalog\Barbershops\Domain\ValueObjects\SocialNetwork;
use Src\Catalog\Barbershops\Infrastructure\Persistence\Models\BarbershopModel;
use Src\Shared\Infrastructure\Storage\MediaUrls;

final readonly class EloquentPublicBarbershopReader implements PublicBarbershopReader
{
    /** Read the barbershop whose link matches, with one query. */
    public function findByLink(PublicLink $link): ?PublicBarbershop
    {
        $barbershop = BarbershopModel::query()->where('public_link', $link->value)->first();

        if ($barbershop === null) {
            return null;
        }

        $socialLinks = [];
        foreach (SocialNetwork::cases() as $network) {
            $url = $barbershop->getAttribute($network->value.'_url');

            if (is_string($url) && $url !== '') {
                $socialLinks[$network->value] = $url;
            }
        }

        return new PublicBarbershop(
            $barbershop->id,
            $barbershop->name,
            $barbershop->city,
            $barbershop->phone,
            $barbershop->address,
            $barbershop->contact_email,
            $socialLinks,
            $barbershop->waitlist_enabled,
            MediaUrls::of($barbershop->logo_path),
            MediaUrls::of($barbershop->banner_path),
            $barbershop->getAttribute('blocked_at') !== null,
        );
    }
}
