<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Services\TeamService;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Delete my account" removes the person everywhere, and only the person.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $leaver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create(['name' => 'Owner Ali']);
        // Mixed case on purpose: invitations store the address in lower case.
        $this->leaver = User::factory()->withRole(Roles::STAFF)->create(['name' => 'Zulaikha Unik', 'email' => 'Zulaikha.Unik@example.com']);
    }

    private function deleteAccount(User $user, string $password = 'password')
    {
        return $this->actingAs($user->fresh())->delete('/settings/privacy/account', ['password' => $password]);
    }

    /**
     * Every table and row that still mentions the person.
     *
     * @return array<int, string>
     */
    private function mentions(string ...$needles): array
    {
        $found = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false) as $table) {
            foreach (DB::table($table)->get() as $row) {
                $text = mb_strtolower((string) json_encode($row));
                foreach ($needles as $needle) {
                    if (str_contains($text, mb_strtolower($needle))) {
                        $found[] = "{$table}: {$text}";
                    }
                }
            }
        }

        return $found;
    }

    #[Test]
    public function no_table_mentions_the_person_afterwards(): void
    {
        Notification::fake();
        $shop = $this->defaultTeam;
        $teams = app(TeamService::class);

        // Things others did to them, which name them in the audit log.
        $this->actingAs($this->owner);
        $teams->changeRole($shop, $this->leaver, Roles::VIEWER);
        $teams->changeRole($shop, $this->leaver, Roles::STAFF);
        $former = Team::factory()->create();
        $former->users()->attach([$this->owner->id, $this->leaver->id]);
        $this->leaver->setTeamRole($former, Roles::STAFF);
        $teams->removeMember($former, $this->leaver);
        $teams->invite($former, $this->owner, 'zulaikha.unik@example.com', Roles::STAFF);

        // One more they accepted; the one above they never did. Then they
        // changed their email address, and were invited at the new one.
        $third = Team::factory()->create();
        $invitation = $teams->invite($third, $this->owner, 'zulaikha.unik@example.com', Roles::VIEWER);
        $teams->accept($invitation, $this->leaver);
        $this->actingAs($this->leaver)->put('/user/profile-information', ['name' => 'Zulaikha Unik', 'email' => 'zulaikha.new@example.com'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner);
        $teams->invite($former, $this->owner, 'zulaikha.new@example.com', Roles::ADMIN);

        // Their own work, logins and tokens.
        $this->actingAs($this->leaver);
        app(CurrentTeam::class)->set($shop);
        $product = Product::factory()->create(['name' => 'Kaya Jam']);
        $this->leaver->createToken('Zulaikha till');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->leaver->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => 'zulaikha.new@example.com', 'token' => 'x']);
        DB::table('notifications')->insert([
            'id' => fake()->uuid(), 'type' => 'x', 'notifiable_type' => $this->leaver->getMorphClass(), 'notifiable_id' => $this->leaver->id,
            'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNotEmpty($this->mentions('zulaikha'));

        $this->deleteAccount($this->leaver)->assertRedirect('/')->assertSessionHas('success');

        $this->assertGuest();
        $this->assertNull(User::find($this->leaver->id));
        $this->assertSame([], $this->mentions('zulaikha'));
        foreach (['personal_access_tokens' => 'tokenable_id', 'notifications' => 'notifiable_id', 'model_has_roles' => 'model_id', 'team_user' => 'user_id', 'sessions' => 'user_id'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, $this->leaver->id)->count(), $table);
        }

        // The shop keeps its records, without the name.
        $this->assertNotNull($product->fresh());
        $this->assertSame(1, $product->stockMovements()->count());
        $descriptions = Activity::withoutGlobalScope('team')->pluck('description');
        $this->assertContains('removed a deleted user from the shop', $descriptions);
        $this->assertContains("changed a deleted user's role from staff to viewer", $descriptions);
        $this->assertContains('invited a deleted user as viewer', $descriptions);
        $this->assertContains('deleted their account and left the shop', $descriptions);
        Notification::assertSentOnDemand(AccountDeletedNotification::class, fn ($n, $channels, $to) => $to->routes['mail'] === 'zulaikha.new@example.com');

        $this->actingAs($this->owner->fresh())->get('/activity')->assertOk()->assertSee('Deleted user')->assertDontSee('Zulaikha');
        $this->actingAs($this->owner->fresh())->get("/products/{$product->id}")->assertOk()->assertSee('System or deleted user');
    }

    #[Test]
    public function a_shop_only_they_use_is_deleted_too(): void
    {
        $solo = User::factory()->create(['current_team_id' => null]);
        $solo->teams()->detach();
        $shop = app(TeamService::class)->create($solo, 'Kedai Solo');

        $this->actingAs($solo->fresh())->get('/settings/privacy')->assertSee('Kedai Solo')->assertSee('will be deleted too');
        $this->deleteAccount($solo)->assertRedirect('/');

        $this->assertNull($shop->fresh());
        $this->assertNull($solo->fresh());
        $this->assertNotNull($this->defaultTeam->fresh());
    }

    #[Test]
    public function an_owner_must_settle_a_shared_shop_first(): void
    {
        $this->actingAs($this->owner)->get('/settings/privacy')->assertSee('Hand over or delete that shop');

        $this->deleteAccount($this->owner)
            ->assertRedirect('/settings/privacy#delete-account')
            ->assertSessionHasErrorsIn('deleteAccount', 'account');
        $this->assertNotNull($this->owner->fresh());

        app(TeamService::class)->transfer($this->defaultTeam, $this->owner, $this->leaver);
        $this->deleteAccount($this->owner)->assertRedirect('/');

        $this->assertNull($this->owner->fresh());
        $this->assertNotNull($this->defaultTeam->fresh());
        $this->assertSame(Roles::OWNER, $this->leaver->fresh()->teamRole($this->defaultTeam));
    }

    #[Test]
    public function emails_still_waiting_to_be_sent_leave_nothing_behind(): void
    {
        config(['queue.default' => 'database']);
        app(TeamService::class)->transfer($this->defaultTeam, $this->owner, $this->leaver);
        $this->assertGreaterThan(0, DB::table('jobs')->count());

        // The old owner, the new owner and the shop are all gone before the queue runs.
        $this->deleteAccount($this->owner)->assertRedirect('/');
        $this->deleteAccount($this->leaver)->assertRedirect('/');
        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame([], $this->mentions('Owner Ali', 'zulaikha'));
    }

    #[Test]
    public function it_needs_the_password(): void
    {
        $this->deleteAccount($this->leaver, 'wrong')
            ->assertRedirect('/settings/privacy#delete-account')
            ->assertSessionHasErrorsIn('deleteAccount', 'password');

        $this->assertNotNull($this->leaver->fresh());
        $this->assertAuthenticated();
    }

    #[Test]
    public function a_remembered_login_does_not_bring_the_account_back(): void
    {
        $this->leaver->forceFill(['remember_token' => 'remember-me'])->save();

        $this->deleteAccount($this->leaver)->assertRedirect('/');

        $this->assertSame(0, User::where('email', 'like', 'zulaikha%')->count());
    }

    #[Test]
    public function people_without_a_shop_or_a_verified_email_can_delete_their_account(): void
    {
        $user = User::factory()->unverified()->create();
        $user->teams()->detach();

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertNull($user->fresh());
    }

    #[Test]
    public function platform_admins_cannot_delete_themselves_here(): void
    {
        $admin = User::factory()->platformAdmin()->create();

        $this->actingAs($admin)->get('/settings/privacy')->assertOk()->assertSee('staff accounts');
        $this->deleteAccount($admin)->assertSessionHasErrorsIn('deleteAccount', 'account');

        $this->assertNotNull($admin->fresh());
    }
}
