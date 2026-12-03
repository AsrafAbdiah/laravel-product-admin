<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\LowStockNotification;
use App\Notifications\TeamInvitationNotification;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InvitationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create(['email' => 'owner@example.com']);
    }

    private function invitation(string $email, string $token = 'plain-token', ?Team $team = null): TeamInvitation
    {
        return ($team ?? $this->defaultTeam)->invitations()->create([
            'email' => $email,
            'role' => Roles::STAFF,
            'token_hash' => TeamInvitation::hashToken($token),
            'invited_by' => $this->owner->id,
            'expires_at' => now()->addWeek(),
        ]);
    }

    #[Test]
    public function a_shop_can_send_at_most_twenty_invitations_an_hour(): void
    {
        Notification::fake();

        for ($i = 1; $i <= 20; $i++) {
            $this->actingAs($this->owner)
                ->post(route('team.invitations.store'), ['email' => "person{$i}@example.com", 'role' => Roles::STAFF])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->owner)
            ->from(route('team.show'))
            ->post(route('team.invitations.store'), ['email' => 'one.too.many@example.com', 'role' => Roles::STAFF])
            ->assertRedirect(route('team.show'))
            ->assertSessionHas('error');

        $this->assertSame(20, $this->defaultTeam->invitations()->count());
    }

    #[Test]
    public function shop_names_cannot_put_links_into_invitation_emails(): void
    {
        $this->defaultTeam->update(['name' => '[Verify your account](https://evil.test)']);
        $invitation = $this->invitation('new.person@example.com');

        $html = (string) (new TeamInvitationNotification($invitation, 'plain-token'))
            ->toMail(Notification::route('mail', 'new.person@example.com'))
            ->render();

        $this->assertStringNotContainsString('href="https://evil.test"', $html);
        $this->assertStringContainsString('[Verify your account](https://evil.test)', html_entity_decode(strip_tags($html)));
    }

    #[Test]
    public function product_names_cannot_put_links_into_low_stock_emails(): void
    {
        $product = Product::factory()->create(['name' => '**Click** [here](https://evil.test)', 'stock' => 0]);

        $html = (string) (new LowStockNotification($product))->toMail($this->owner)->render();

        $this->assertStringNotContainsString('href="https://evil.test"', $html);
        $this->assertStringContainsString('**Click** [here](https://evil.test)', html_entity_decode(strip_tags($html)));
    }

    #[Test]
    public function accepting_an_invitation_never_changes_the_role_of_an_existing_member(): void
    {
        // The owner's address matches a pending staff invitation (e.g. after changing their email).
        $invitation = $this->invitation('owner@example.com');

        $this->actingAs($this->owner)
            ->post(route('invitations.accept', 'plain-token'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->assertSame(Roles::OWNER, $this->owner->fresh()->teamRole($this->defaultTeam));
        $this->assertModelMissing($invitation);
    }

    #[Test]
    public function someone_without_any_shop_can_open_and_accept_an_invitation(): void
    {
        $newcomer = User::factory()->create(['email' => 'newcomer@example.com']);
        $newcomer->teams()->detach();
        $newcomer->forceFill(['current_team_id' => null])->save();
        $this->invitation('newcomer@example.com');

        $this->actingAs($newcomer)->get(route('invitations.show', 'plain-token'))->assertOk();
        $this->actingAs($newcomer)->post(route('invitations.accept', 'plain-token'))->assertRedirect(route('dashboard'));

        $this->assertTrue($newcomer->fresh()->belongsToTeam($this->defaultTeam));
        $this->assertSame(Roles::STAFF, $newcomer->fresh()->teamRole($this->defaultTeam));
    }

    #[Test]
    public function someone_whose_only_shop_is_suspended_can_still_join_another(): void
    {
        $member = User::factory()->create(['email' => 'stuck@example.com']);
        $this->defaultTeam->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Test'])->save();

        $otherShop = Team::factory()->create(['name' => 'Open Shop']);
        $this->invitation('stuck@example.com', 'other-token', $otherShop);

        $this->actingAs($member)->post(route('invitations.accept', 'other-token'))->assertRedirect(route('dashboard'));

        $this->actingAs($member->fresh())->get('/dashboard')->assertOk();
        $this->assertSame($otherShop->id, $member->fresh()->current_team_id);
    }
}
