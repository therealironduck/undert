<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\table;

#[Signature('app:admin:list')]
#[Description('List admin users and their Steam IDs')]
class ListAdmins extends Command
{
    public function handle(): int
    {
        intro('Admin users');

        $admins = User::query()
            ->where('is_admin', true)
            ->orderBy('name')
            ->get(['name', 'steam_id']);

        if ($admins->isEmpty()) {
            info('There are no admin users.');

            return self::SUCCESS;
        }

        table(
            ['Name', 'Steam ID'],
            $admins->map(fn (User $admin): array => [$admin->name, (string) $admin->steam_id])->all(),
        );

        return self::SUCCESS;
    }
}
