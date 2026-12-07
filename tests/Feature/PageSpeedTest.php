<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, string>
     */
    private function queriesFor(User $user, string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user->fresh())->get($url)->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    #[Test]
    public function the_team_page_runs_the_same_queries_however_many_members_there_are(): void
    {
        $owner = User::factory()->admin()->create();
        User::factory()->withRole(Roles::STAFF)->create();
        $this->queriesFor($owner, '/team');   // warm the permission cache
        $few = count($this->queriesFor($owner, '/team'));

        User::factory()->count(10)->withRole(Roles::STAFF)->create();

        $this->assertCount($few, $this->queriesFor($owner, '/team'));
    }

    #[Test]
    public function only_people_who_can_see_the_trash_have_it_counted(): void
    {
        $countsTrash = fn (User $user) => collect($this->queriesFor($user, '/notifications'))
            ->contains(fn (string $sql) => str_contains($sql, '"products"."deleted_at" is not null'));

        $this->assertTrue($countsTrash(User::factory()->admin()->create()));
        $this->assertFalse($countsTrash(User::factory()->withRole(Roles::VIEWER)->create()));
    }

    #[Test]
    public function app_pages_only_load_the_fonts_they_use(): void
    {
        $owner = User::factory()->admin()->create();

        $this->actingAs($owner)->get('/dashboard')->assertSee('plus-jakarta-sans-400')->assertDontSee('instrument-serif');
        $this->get('/')->assertSee('plus-jakarta-sans-400')->assertSee('instrument-serif');
        $this->get('/')->assertDontSee('format("woff")', false);
    }
}
