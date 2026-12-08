<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Src\Notifications\Notices\Application\Contracts\NoticeChannel;
use Src\Notifications\Notices\Application\DTOs\NoticeType;
use Src\Reservations\Reservations\Domain\Events\SpaceReleased;
use Src\Reservations\Reservations\Infrastructure\Jobs\ExpireTemporaryReservationJob;
use Src\Shared\Domain\Contracts\Clock;
use Tests\Support\Notifications\RecordingNoticeChannel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Reservations\SeedsBookableBarbershops;
use Tests\Support\Reservations\SeedsReservations;
use Tests\Support\Shared\MutableClock;
use Tests\TestCase;

/**
 * Blocking a barbershop for unpaid rent undoes nothing (PL-10, RF-59): what a process without a session does keeps working in a barbershop that was
 * blocked after the customer booked. The notice of the gateway is proved in `BlockingKeepsOperationsTest`; here the expiry of a temporary reservation
 * and the reminder of a confirmed one, which go through the queue with the barbershop in their payload and never through the middleware of the routes.
 * Today is Friday 1 March 2030, 8:00; Ana books Tuesday 5 March at 10:00.
 */
final class BlockedBarbershopKeepsProcessesTest extends TestCase
{
    use RefreshDatabaseAsOwner;
    use SeedsBookableBarbershops;
    use SeedsReservations;

    private RecordingNoticeChannel $channel;

    private MutableClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['queue.default' => 'database', 'notices.mail_per_second' => 100]);
        $this->channel = new RecordingNoticeChannel;
        $this->app->instance(NoticeChannel::class, $this->channel);

        $this->seedBookableBarbershops();
        $this->clock = new MutableClock(new DateTimeImmutable('2030-03-01 08:00:00', new DateTimeZone('America/Costa_Rica')));
        $this->app->instance(Clock::class, $this->clock);
        $this->scopeQueriesTo($this->puraNavaja);
    }

    /** The window of a temporary reservation closes after the block and the task still expires it and announces its space (RE-05, PL-10). */
    public function test_a_temporary_reservation_still_expires_in_a_blocked_barbershop(): void
    {
        Event::fake([SpaceReleased::class]);
        Queue::fake();
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['payment_mode' => 'deposit', 'deposit_percentage' => 30, 'payment_gateway' => 'onvo']);
        [$ana] = $this->insertCustomer($this->puraNavaja, 'Ana Rojas');
        $this->actAs($ana);
        $id = (string) $this->postJson($this->reservationsUrl($this->puraNavaja), $this->booking())->assertCreated()->json('data.id');
        $this->block();

        $this->clock->moveTo(new DateTimeImmutable('2030-03-01 08:10:01', new DateTimeZone('America/Costa_Rica')));
        $job = new ExpireTemporaryReservationJob($id, $this->puraNavaja);
        $this->app->call($job->handle(...));

        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('expired', DB::table('reservations')->where('id', $id)->value('status'));
        Event::assertDispatchedTimes(SpaceReleased::class, 1);
        $this->assertNotNull($this->blockedAt(), 'The barbershop stays blocked: nothing here unblocks it.');
    }

    /** The reminder of a reservation confirmed before the block still goes out, once, to its customer (NO-03, PL-10). */
    public function test_a_reminder_is_still_sent_from_a_blocked_barbershop(): void
    {
        [$ana] = $this->insertCustomer($this->puraNavaja, 'Ana Rojas');
        $this->actAs($ana);
        $id = (string) $this->postJson($this->reservationsUrl($this->puraNavaja), $this->booking())->assertCreated()->json('data.id');
        DB::table('jobs')->where('payload', 'like', '%SendNoticeJob%')->delete();
        $this->work();
        DB::table('jobs')->where('payload', 'like', '%SendNoticeJob%')->delete();
        $this->assertSame(2, DB::table('jobs')->where('payload', 'like', '%SendReminderJob%')->count());
        $this->block();

        $this->clock->moveTo(new DateTimeImmutable('2030-03-04 10:00:00', new DateTimeZone('America/Costa_Rica')));
        DB::table('jobs')->where('id', DB::table('jobs')->where('payload', 'like', '%SendReminderJob%')->min('id'))->update(['available_at' => 0]);
        $this->work();

        $this->assertSame([NoticeType::Reminder], array_map(static fn ($notice): NoticeType => $notice->type, $this->channel->sent));
        $this->assertNotNull(DB::table('reservation_reminders')->where('reservation_id', $id)->where('kind', '24h')->value('sent_at'));
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertNotNull($this->blockedAt());
    }

    /** Block the barbershop the way the daily task of the rent does: only `blocked_at`. */
    private function block(): void
    {
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['blocked_at' => '2030-03-01 08:05:00-06']);
    }

    private function blockedAt(): mixed
    {
        return DB::table('barbershops')->where('id', $this->puraNavaja)->value('blocked_at');
    }

    /** Run what the queue has, as one `queue:work` process does until it is empty. */
    private function work(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 2048, '--quiet' => true]));
    }
}
