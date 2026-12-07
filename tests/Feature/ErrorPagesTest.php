<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_unknown_address_shows_our_own_page(): void
    {
        // No route matched, so there is no session here: the page can't rely on one.
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('find that page')
            ->assertSee('Go to dashboard');
    }

    #[Test]
    public function another_shops_product_and_the_admin_area_look_like_any_other_missing_page(): void
    {
        $owner = User::factory()->admin()->create();
        app(CurrentTeam::class)->set(Team::factory()->create());
        $theirs = Product::factory()->create();
        app(CurrentTeam::class)->set($this->defaultTeam);

        foreach (["/products/{$theirs->id}", '/admin'] as $url) {
            $this->actingAs($owner)->get($url)
                ->assertNotFound()
                ->assertSee('find that page')
                ->assertDontSee('App\\Models');
        }
    }

    #[Test]
    public function a_403_gives_our_reason_when_there_is_one(): void
    {
        $viewer = User::factory()->withRole(Roles::VIEWER)->create();
        $this->actingAs($viewer)->get('/products/create')
            ->assertForbidden()
            ->assertSee('Your role in this shop')
            ->assertDontSee('This action is unauthorized');

        $this->defaultTeam->update(['plan' => 'free']);
        $owner = User::factory()->admin()->create();
        $this->actingAs($owner)->get('/products/import')
            ->assertForbidden()
            ->assertSee('part of the Pro plan');
    }

    #[Test]
    public function an_expired_invitation_says_so(): void
    {
        $user = User::factory()->create();
        $this->defaultTeam->invitations()->create([
            'email' => $user->email,
            'role' => Roles::STAFF,
            'token_hash' => TeamInvitation::hashToken('old-token'),
            'invited_by' => $user->id,
            'expires_at' => now()->subDay(),
        ]);

        $this->actingAs($user)->get('/invitations/old-token')
            ->assertGone()
            ->assertSee('This invitation has expired. Ask for a new one.');
    }

    #[Test]
    public function a_crash_shows_a_friendly_page_and_leaks_nothing(): void
    {
        config(['app.debug' => false]);
        Route::get('/crash', fn () => throw new RuntimeException('secret database password'));

        $this->get('/crash')
            ->assertServerError()
            ->assertSee('Something went wrong on our side')
            ->assertDontSee('secret database password')
            ->assertDontSee('RuntimeException');
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function otherCodes(): array
    {
        return [
            'expired form' => [419, 'This page sat open too long'],
            'too many requests' => [429, 'Too many tries'],
            'maintenance' => [503, 'Back in a few minutes'],
        ];
    }

    #[Test]
    #[DataProvider('otherCodes')]
    public function the_other_codes_have_pages_too(int $code, string $title): void
    {
        Route::get('/fails', fn () => abort($code));

        $this->get('/fails')->assertStatus($code)->assertSee($title);
    }

    #[Test]
    public function the_api_still_answers_errors_in_json(): void
    {
        $this->getJson('/api/no-such-endpoint')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }
}
