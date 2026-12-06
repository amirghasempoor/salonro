<?php

namespace Expert\Application\Console\Commands;

use App\Enums\Roles;
use App\Models\Expert;
use Illuminate\Console\Command;

/**
 * The admin role is granted or taken from the server only, never through the API.
 */
class GrantAdmin extends Command
{
    protected $signature = 'admin:grant {phone_number : The expert\'s phone number} {--revoke : Take the admin role away instead}';

    protected $description = 'Give an expert the platform admin role, or take it away';

    public function handle(): int
    {
        $expert = Expert::query()->where('phone_number', $this->argument('phone_number'))->first();

        if ($expert === null) {
            $this->error('No expert has that phone number.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $expert->removeRole(Roles::Admin->value);
            $this->info("{$expert->phone_number} is no longer an admin.");
        } else {
            $expert->assignRole(Roles::Admin->value);
            $this->info("{$expert->phone_number} is now an admin.");
        }

        return self::SUCCESS;
    }
}
