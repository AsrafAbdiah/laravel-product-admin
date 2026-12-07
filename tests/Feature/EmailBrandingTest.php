<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Notifications\LowStockNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmailBrandingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function our_emails_and_the_built_in_account_emails_share_the_bandaros_look(): void
    {
        $user = User::factory()->create();

        $emails = [
            'low stock' => new LowStockNotification(Product::factory()->create(['stock' => 2])),
            'verify email' => new VerifyEmail,
            'reset password' => new ResetPassword('some-token'),
        ];

        foreach ($emails as $name => $notification) {
            $html = (string) $notification->toMail($user)->render();

            $this->assertMatchesRegularExpression('/Bandar<span[^>]*color: #c85a32[^>]*>OS<\/span>/', $html, "{$name}: wordmark");
            $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*background-color: #b9512b/', $html, "{$name}: button colour");
            $this->assertStringContainsString('Inventory for small shops', $html, "{$name}: footer");
            $this->assertStringNotContainsStringIgnoringCase('laravel.com', $html, "{$name}: no Laravel branding");
        }
    }
}
