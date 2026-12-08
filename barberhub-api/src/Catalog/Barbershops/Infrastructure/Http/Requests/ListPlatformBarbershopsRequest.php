<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http\Requests;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;
use Src\Catalog\Barbershops\Infrastructure\Http\BarbershopStatusNames;

#[SchemaName('ConsultaBarberiasDePlataforma')]
final class ListPlatformBarbershopsRequest extends FormRequest
{
    /**
     * Validation rules for the filters of the list of the operator.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /** Solo las barberías en este estado: `activa` o `bloqueada`. Sin él, todas. */
            'estado' => ['sometimes', 'nullable', 'string', Rule::in(BarbershopStatusNames::names())],
            /** Texto que debe contener el nombre de la barbería. No distingue mayúsculas ni tildes. */
            'buscar' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }

    /** The status to keep, or null when none came. */
    public function status(): ?BarbershopStatus
    {
        $status = $this->input('estado');

        return is_string($status) && $status !== '' ? BarbershopStatusNames::status($status) : null;
    }

    /** The text to search in the name, trimmed, or null when none came. */
    public function search(): ?string
    {
        $search = $this->input('buscar');

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }
}
