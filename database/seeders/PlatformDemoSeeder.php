<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Support\Facades\Date;

/**
 * Demo data for the platform admin area: a few more shops that signed up over
 * the past weeks (for the overview chart) and the BandarOS staff account.
 *
 * Run by DatabaseSeeder, or on its own on an existing database:
 *   php artisan db:seed --class=PlatformDemoSeeder
 */
class PlatformDemoSeeder extends DatabaseSeeder
{
    public function run(): void
    {
        config(['queue.default' => 'sync']);

        // Shops that signed up over the past weeks, so the platform
        // admin's overview has a realistic list and "new shops per week" chart.
        $today = now()->toImmutable();
        foreach (self::OTHER_SHOPS as [$name, $plan, $weeksAgo, $ownerName, $ownerEmail, $items]) {
            Date::setTestNow($today->subWeeks($weeksAgo)->subDays($weeksAgo % 3));
            $shop = Team::create(['name' => $name, 'plan' => $plan]);
            $this->seedShop($shop, [[$ownerName, $ownerEmail, Roles::OWNER]], ['General' => $items], withHistory: false);
        }
        Date::setTestNow();

        // BandarOS staff: opens /admin, belongs to no shop.
        app(CurrentTeam::class)->set(null);
        User::factory()->platformAdmin()->create([
            'name' => 'BandarOS Support',
            'email' => 'platform@example.com',
            'password' => 'password',
        ]);
    }

    /**
     * name, plan, signed up N weeks ago, owner name, owner email, products
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: string, 4: string, 5: array<int, array{0: string, 1: float, 2: int, 3: string}>}>
     */
    private const OTHER_SHOPS = [
        ['Kedai Runcit Pak Ali', 'free', 1, 'Ali Hassan', 'ali@example.com', [
            ['Beras Wangi 5kg', 28.5, 40, 'Fragrant rice, 5 kg bag.'],
            ['Minyak Masak 2kg', 14.9, 25, 'Cooking oil, 2 kg bottle.'],
            ['Gula Pasir 1kg', 3.2, 60, 'White sugar, 1 kg.'],
        ]],
        ['Butik Aisyah', 'pro', 2, 'Aisyah Rahman', 'aisyah@example.com', [
            ['Baju Kurung Moden', 159.0, 12, 'Modern baju kurung, cotton.'],
            ['Tudung Bawal Satin', 35.0, 48, 'Satin square headscarf.'],
        ]],
        ['Kedai Buku Ilmu', 'free', 3, 'Farid Osman', 'farid@example.com', [
            ['Kamus Dewan', 89.0, 6, 'Malay dictionary, 4th edition.'],
            ['Buku Latihan Matematik', 12.5, 30, 'Primary school maths workbook.'],
        ]],
        ['Bakeri Manis', 'free', 3, 'Mei Ling', 'meiling@example.com', [
            ['Roti Sardin', 2.5, 20, 'Sardine bun, baked daily.'],
            ['Kek Pandan', 25.0, 5, 'Pandan chiffon cake, whole.'],
        ]],
        ['Farmasi Sejahtera', 'pro', 5, 'Dr. Kumar', 'kumar@example.com', [
            ['Panadol 500mg', 9.9, 80, 'Paracetamol, 20 tablets.'],
            ['Vitamin C 1000mg', 29.9, 35, 'Effervescent, 20 tablets.'],
            ['Hand Sanitiser 500ml', 15.0, 4, 'Alcohol-based gel.'],
        ]],
        ['Kedai Hardware Ah Seng', 'free', 7, 'Tan Ah Seng', 'ahseng@example.com', [
            ['Paku 2 inci (1kg)', 7.5, 50, 'Steel nails, 2 inch.'],
            ['Cat Dinding 5L', 65.0, 9, 'Interior wall paint, white.'],
        ]],
    ];
}
