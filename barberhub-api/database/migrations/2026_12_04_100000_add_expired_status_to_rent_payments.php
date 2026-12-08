<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A rent payment that stays pending past its validity expires (RF-59): it stops being the pending one of its barbershop, so the owner can
     * pay again, but it keeps its charge in the provider, because a notice that approves it late still has to settle its installments. The
     * partial unique index on `status = 'pending'` is untouched: an expired payment no longer counts for it.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE rent_payments DROP CONSTRAINT rent_payments_status_check');
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'failed', 'expired'))");
    }

    /** Restore the previous check. It fails while an expired payment exists: the record of what was charged is never rewritten. */
    public function down(): void
    {
        DB::statement('ALTER TABLE rent_payments DROP CONSTRAINT rent_payments_status_check');
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'failed'))");
    }
};
