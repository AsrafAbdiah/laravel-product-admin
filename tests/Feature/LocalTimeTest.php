<?php

namespace Tests\Feature;

use App\Exports\ProductsExport;
use App\Models\Product;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Services\PlatformStats;
use App\Support\CurrentTeam;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dates are stored in UTC and shown in BANDAROS_TIMEZONE (Malaysia, UTC+8).
 * The times below are late evening UTC, so in Malaysia it's already the next day.
 */
class LocalTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bandaros.timezone' => 'Asia/Kuala_Lumpur']);
        $this->owner = User::factory()->admin()->create();
    }

    #[Test]
    public function pages_show_local_time(): void
    {
        $product = Product::factory()->create(['stock' => 5]);
        $product->forceFill(['created_at' => '2026-12-07 20:30:00'])->saveQuietly();

        $this->actingAs($this->owner)->get("/products/{$product->id}")->assertSee('08 Dec 2026, 04:30');

        config(['bandaros.timezone' => 'UTC']);
        $this->actingAs($this->owner)->get("/products/{$product->id}")->assertSee('07 Dec 2026, 20:30');
    }

    #[Test]
    public function exports_show_local_time(): void
    {
        $product = Product::factory()->create();
        $product->forceFill(['created_at' => '2026-12-07 20:30:00']);

        $this->assertSame('2026-12-08 04:30', last((new ProductsExport(Product::query()))->map($product)));
    }

    #[Test]
    public function the_api_stays_in_utc(): void
    {
        $product = Product::factory()->create();
        $product->forceFill(['created_at' => '2026-12-07 20:30:00'])->saveQuietly();

        Sanctum::actingAs($this->owner, ['*']);
        $this->getJson("/api/products/{$product->id}")->assertJsonPath('data.created_at', '2026-12-07T20:30:00+00:00');
    }

    #[Test]
    public function invitation_emails_use_the_local_date(): void
    {
        $invitation = (new TeamInvitation)->forceFill([
            'team_id' => app(CurrentTeam::class)->id(),
            'email' => 'new@example.com',
            'role' => 'staff',
            'invited_by' => $this->owner->id,
            'expires_at' => '2026-12-07 20:30:00',
        ]);

        $mail = (new TeamInvitationNotification($invitation, 'token'))->toMail($this->owner);

        $this->assertContains('This invitation expires on 8 Dec 2026.', $mail->outroLines);
    }

    #[Test]
    public function the_weekly_summary_goes_out_at_8_on_monday_morning_local_time(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'bandaros:weekly-summary'));

        $this->travelTo('2026-12-07 00:00:00');   // Monday, 8 AM in Malaysia
        $this->assertTrue($event->isDue($this->app));

        $this->travelTo('2026-12-07 08:00:00');   // Monday, 4 PM in Malaysia
        $this->assertFalse($event->isDue($this->app));
    }

    #[Test]
    public function new_shops_are_counted_in_the_local_week(): void
    {
        $this->travelTo('2026-12-06 20:30:00');   // Sunday in UTC, already Monday 7 December in Malaysia
        Team::query()->update(['created_at' => '2026-01-01 00:00:00']);
        Team::factory()->create();

        $weeks = app(PlatformStats::class)->newShopsPerWeek(2);

        $this->assertSame(['2026-11-30', '2026-12-07'], $weeks->map(fn (array $week) => $week['week']->toDateString())->all());
        $this->assertSame([0, 1], $weeks->pluck('count')->all());

        // The week starts at midnight local time (4 PM UTC on Sunday): just before it is last week.
        Team::factory()->create(['created_at' => '2026-12-06 15:59:00']);
        $this->assertSame([1, 1], app(PlatformStats::class)->newShopsPerWeek(2)->pluck('count')->all());
    }
}
