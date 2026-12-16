<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Services\PersonalData;
use App\Services\TeamService;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Download my data": complete for the person, with no secrets, nobody
 * else's details, and nothing from shops they have left.
 */
class PersonalDataTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create(['name' => 'Puan Aminah', 'email' => 'aminah@example.com']);
    }

    /**
     * @return array<string, array<int, array<int, mixed>>> rows by sheet title
     */
    private function sheets(User $user): array
    {
        $path = tempnam(sys_get_temp_dir(), 'data').'.xlsx';
        file_put_contents($path, Excel::raw(app(PersonalData::class)->export($user), ExcelFormat::XLSX));
        $book = IOFactory::load($path);
        @unlink($path);

        return collect($book->getAllSheets())->mapWithKeys(fn ($sheet) => [$sheet->getTitle() => $sheet->toArray()])->all();
    }

    #[Test]
    public function it_contains_the_persons_own_data_from_every_shop_they_are_in(): void
    {
        Notification::fake();
        $this->actingAs($this->user);
        Product::factory()->create(['name' => 'Kaya Jam', 'stock' => 7]);

        $second = Team::factory()->create(['name' => 'Second Shop']);
        $this->user->teams()->attach($second);
        $this->user->setTeamRole($second, Roles::STAFF);
        app(CurrentTeam::class)->set($second);
        Product::factory()->create(['name' => 'Curry Puff', 'stock' => 3]);
        app(CurrentTeam::class)->set($this->defaultTeam);

        $this->user->createToken('Till script', ['read'], now()->addDays(30));
        $sheets = $this->sheets($this->user->fresh());

        $this->assertSame(
            ['Profile', 'Shops', 'Sessions', 'API tokens', 'Notifications', 'Invitations', 'My stock changes', 'My activity'],
            array_keys($sheets),
        );
        $this->assertContains(['Email', 'aminah@example.com'], $sheets['Profile']);
        $this->assertContains(['Second Shop', 'staff'], $sheets['Shops']);
        $this->assertSame(['Till script', 'Read only'], array_slice($sheets['API tokens'][1], 0, 2));
        $this->assertEqualsCanonicalizing(['Kaya Jam', 'Curry Puff'], array_column(array_slice($sheets['My stock changes'], 1), 2));
        $this->assertStringContainsString('Curry Puff', (string) json_encode($sheets['My activity']));
    }

    #[Test]
    public function it_has_no_secrets_and_nobody_elses_details(): void
    {
        Notification::fake();
        $this->actingAs($this->user);
        $service = app(TeamService::class);
        $member = User::factory()->withRole(Roles::STAFF)->create(['name' => 'Encik Other', 'email' => 'other@example.com']);
        $service->invite($this->defaultTeam, $this->user, 'invitee@example.com', Roles::STAFF);
        $service->changeRole($this->defaultTeam, $member, Roles::VIEWER);
        $service->removeMember($this->defaultTeam, $member);
        $this->user->forceFill(['two_factor_secret' => 'TWOFACTORSECRET', 'two_factor_recovery_codes' => 'RECOVERYCODES'])->save();
        $token = $this->user->createToken('Till', ['read']);

        // Someone else's work in the same shop.
        $this->actingAs(User::factory()->admin()->create());
        Product::factory()->create(['name' => 'Not Mine']);

        $sheets = $this->sheets($this->user->fresh());
        $everything = (string) json_encode($sheets);

        foreach (['Encik Other', 'other@example.com', 'invitee@example.com', 'Not Mine', 'TWOFACTORSECRET', 'RECOVERYCODES',
            $this->user->password, $token->accessToken->token, explode('|', $token->plainTextToken)[1]] as $secret) {
            $this->assertStringNotContainsString((string) json_encode($secret), $everything);
            $this->assertStringNotContainsString($secret, $everything);
        }
        $this->assertContains('removed another person from the shop', array_column($sheets['My activity'], 2));
    }

    #[Test]
    public function work_in_a_shop_they_left_is_not_included(): void
    {
        $this->actingAs($this->user);
        $shop = Team::factory()->create(['name' => 'Former Shop']);
        $this->user->teams()->attach($shop);
        $this->user->setTeamRole($shop, Roles::STAFF);
        app(CurrentTeam::class)->set($shop);
        Product::factory()->create(['name' => 'Trade Secret Sambal']);
        app(CurrentTeam::class)->set($this->defaultTeam);
        app(TeamService::class)->leave($shop, $this->user);

        $everything = (string) json_encode($this->sheets($this->user->fresh()));

        $this->assertStringNotContainsString('Trade Secret Sambal', $everything);
        $this->assertStringNotContainsString('Former Shop', $everything);
    }

    #[Test]
    public function text_that_looks_like_a_formula_is_made_harmless(): void
    {
        $this->user->update(['name' => '=HYPERLINK("https://evil.test")']);

        $this->assertContains(['Name', '\'=HYPERLINK("https://evil.test")'], $this->sheets($this->user->fresh())['Profile']);
    }

    #[Test]
    public function downloading_needs_the_password(): void
    {
        $this->actingAs($this->user)->post('/settings/privacy/download', ['password' => 'wrong'])
            ->assertRedirect('/settings/privacy#download')
            ->assertSessionHasErrorsIn('downloadData', 'password');

        $this->actingAs($this->user)->post('/settings/privacy/download', ['password' => 'password'])
            ->assertOk()
            ->assertDownload();
    }

    #[Test]
    public function someone_without_a_shop_gets_only_their_own_data(): void
    {
        Product::factory()->create(['name' => 'Secret Product']);
        $loner = User::factory()->create();
        $loner->teams()->detach();

        $sheets = $this->sheets($loner->fresh());

        $this->assertCount(1, $sheets['My stock changes']);
        $this->assertStringNotContainsString('Secret Product', (string) json_encode($sheets));
        $this->actingAs($loner->fresh())->post('/settings/privacy/download', ['password' => 'password'])->assertOk();
    }
}
