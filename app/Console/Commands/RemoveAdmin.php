<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\select;

#[Signature('app:admin:remove')]
#[Description('Choose an admin user and revoke admin access')]
class RemoveAdmin extends Command
{
    public function handle(): int
    {
        intro('Remove an admin');

        $admins = User::query()
            ->where('is_admin', true)
            ->orderBy('name')
            ->get(['id', 'name', 'steam_id', 'is_admin']);

        if ($admins->isEmpty()) {
            info('There are no admin users.');

            return self::SUCCESS;
        }

        $choices = $admins->mapWithKeys(fn (User $admin): array => [
            $admin->id => $admin->name.' ('.$admin->steam_id.')',
        ])->all();
        $adminId = select('Choose an admin to remove', $choices);
        $admin = User::query()->where('is_admin', true)->findOrFail($adminId);

        $admin->is_admin = false;
        $admin->save();

        outro($admin->name.' is no longer an admin.');

        return self::SUCCESS;
    }
}
