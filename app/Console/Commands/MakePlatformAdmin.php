<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bandaros:make-admin {email : The user\'s email address} {--revoke : Remove admin access instead}')]
#[Description('Give a user access to the /admin platform area (or take it away)')]
class MakePlatformAdmin extends Command
{
    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }

        $admin = ! $this->option('revoke');

        // forceFill: is_platform_admin is deliberately not mass-assignable.
        $user->forceFill(['is_platform_admin' => $admin])->save();

        $this->info($admin
            ? "{$user->email} is now a platform admin."
            : "{$user->email} is no longer a platform admin.");

        return self::SUCCESS;
    }
}
