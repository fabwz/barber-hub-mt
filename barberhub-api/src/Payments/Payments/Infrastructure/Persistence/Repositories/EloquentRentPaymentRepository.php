<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Persistence\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\ActivePaymentExistsException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Domain\ValueObjects\ProviderAmount;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;
use Src\Payments\Payments\Infrastructure\Persistence\Models\RentPaymentModel;
use Src\Shared\Domain\Contracts\BarbershopContext;
use Src\Shared\Domain\ValueObjects\BarbershopId;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class EloquentRentPaymentRepository implements RentPaymentRepository
{
    private const string UNIQUE_VIOLATION = '23505';

    /** The exchange rate is stored as an integer of ten-thousandths of a colon per unit of the currency of the provider. */
    private const int RATE_SCALE = 10000;

    /** The unique index that lets a barbershop have one rent payment pending at a time. */
    private const string PENDING_INDEX = 'rent_payments_one_pending_per_barbershop_idx';

    /** Receive the port that tells which barbershop the operation belongs to. */
    public function __construct(private BarbershopContext $context) {}

    /** Generate a time-ordered UUID for a new rent payment. */
    public function nextId(): RentPaymentId
    {
        return new RentPaymentId((string) Str::uuid7());
    }

    /**
     * Insert the rent payment with its installments once; afterwards the charge in the provider, the status and the reason of a failure change. A
     * second payment pending of the same barbershop is rejected by the unique index and translated here, so a repeated press of the pay button
     * never creates two.
     */
    public function save(RentPayment $payment): void
    {
        $values = [
            'status' => $payment->status->value,
            'provider_currency' => $payment->providerAmount?->currency,
            'provider_amount' => $payment->providerAmount?->minorUnits,
            'provider_exchange_rate' => $payment->providerAmount === null || $payment->providerAmount->exchangeRate === null ? null : (int) round((float) $payment->providerAmount->exchangeRate * self::RATE_SCALE),
            'provider_payment_id' => $payment->providerPaymentId,
            'provider_capture_id' => $payment->providerCaptureId,
            'failure_reason' => $payment->failureReason,
            'updated_at' => $payment->updatedAt,
        ];

        try {
            // A savepoint inside the transaction of the request, so the rejected write does not abort the caller's transaction.
            DB::transaction(function () use ($payment, $values): void {
                $model = $this->ofBarbershop()->find($payment->id->value);

                if ($model !== null) {
                    $model->update($values);

                    return;
                }

                RentPaymentModel::query()->create([
                    'id' => $payment->id->value,
                    'barbershop_id' => $this->context->current()->value,
                    'provider' => $payment->provider->value,
                    'method' => $payment->method->value,
                    'amount' => $payment->amount->colones,
                    'created_by_user_id' => $payment->startedBy->value,
                    'created_at' => $payment->createdAt,
                    ...$values,
                ]);

                DB::table('rent_payment_installments')->insert(array_map(fn (string $installmentId): array => [
                    'rent_payment_id' => $payment->id->value,
                    'rent_installment_id' => $installmentId,
                    'barbershop_id' => $this->context->current()->value,
                ], $payment->installmentIds));
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === self::UNIQUE_VIOLATION && str_contains($exception->getMessage(), self::PENDING_INDEX)) {
                throw ActivePaymentExistsException::create();
            }

            throw $exception;
        }
    }

    /** Find the rent payment among those of the current barbershop. */
    public function find(RentPaymentId $id): ?RentPayment
    {
        $model = $this->ofBarbershop()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    /** Find the rent payment among those of the current barbershop, locking its row. */
    public function findForUpdate(RentPaymentId $id): ?RentPayment
    {
        $model = $this->ofBarbershop()->whereKey($id->value)->lockForUpdate()->first();

        return $model === null ? null : $this->toDomain($model);
    }

    /** Find the pending rent payment of the current barbershop, locking its row: a notice that approves it and the press that expires it take turns. */
    public function findPending(): ?RentPayment
    {
        $model = $this->ofBarbershop()->where('status', PaymentStatus::Pending->value)->lockForUpdate()->first();

        return $model === null ? null : $this->toDomain($model);
    }

    /**
     * Scope the query to the current barbershop; the row-level policy is the second barrier.
     *
     * @return Builder<RentPaymentModel>
     */
    private function ofBarbershop(): Builder
    {
        return RentPaymentModel::query()->where('barbershop_id', $this->context->current()->value);
    }

    /** Rebuild the aggregate from its stored state, with the installments it settles. */
    private function toDomain(RentPaymentModel $model): RentPayment
    {
        /** @var list<string> $installmentIds */
        $installmentIds = DB::table('rent_payment_installments')
            ->where('barbershop_id', $model->barbershop_id)
            ->where('rent_payment_id', $model->id)
            ->orderBy('rent_installment_id')
            ->pluck('rent_installment_id')
            ->all();

        return RentPayment::reconstitute(
            new RentPaymentId($model->id),
            new BarbershopId($model->barbershop_id),
            new UserId($model->created_by_user_id),
            PaymentProvider::from($model->provider),
            PaymentMethod::from($model->method),
            Money::of($model->amount),
            $installmentIds,
            $model->provider_payment_id,
            $model->provider_currency === null || $model->provider_amount === null ? null : ProviderAmount::of($model->provider_currency, $model->provider_amount, $model->provider_exchange_rate === null ? null : number_format($model->provider_exchange_rate / self::RATE_SCALE, 4, '.', '')),
            PaymentStatus::from($model->status),
            $model->failure_reason,
            $model->created_at,
            $model->updated_at,
            $model->provider_capture_id,
        );
    }
}
