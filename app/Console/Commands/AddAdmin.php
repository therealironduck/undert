<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\intro;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\search;
use function Laravel\Prompts\warning;

#[Signature('app:admin:add')]
#[Description('Find a user by name and grant admin access')]
class AddAdmin extends Command
{
    public function handle(): int
    {
        intro('Add an admin');

        if (! User::query()->where('is_admin', false)->exists()) {
            warning('There are no non-admin users to add.');

            return self::FAILURE;
        }

        $userId = search(
            label: 'Search users by name',
            options: fn (string $name): array => User::query()
                ->where('is_admin', false)
                ->where('name', 'like', '%'.$name.'%')
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'steam_id'])
                ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' ('.$user->steam_id.')'])
                ->all(),
            placeholder: 'Type a name...',
        );

        $user = User::query()->findOrFail($userId);

        $user->is_admin = true;
        $user->save();

        outro($user->name.' is now an admin.');

        return self::SUCCESS;
    }
}
