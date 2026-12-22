<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Actions\ProvisionRoles;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** There is no default admin and no web route to create one (SECURITY_POLICY §1.5). */
final class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:create-admin {email} {name}';

    protected $description = 'Create a platform super admin. MFA enrolment is forced at first sign-in.';

    public function handle(ProvisionRoles $roles, AuditLogger $audit): int
    {
        $data = [
            'email' => mb_strtolower((string) $this->argument('email')),
            'name' => (string) $this->argument('name'),
            // Asked for, not an argument: arguments end up in shell history.
            'password' => (string) $this->secret('Password (12+ characters)'),
        ];

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'name' => ['required', 'max:125'],
            'password' => ['required', new StrongPassword([$data['name'], $data['email']])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(static function () use ($data, $roles, $audit): void {
            $roles->catalogue();
            $user = new User($data);
            $user->forceFill(['email_verified_at' => now()])->save();
            $roles->assignPlatformAdmin($user);
            $audit->record('platform.admin_created', $user);
        });

        $this->info('Created. Sign in to enrol MFA.');

        return self::SUCCESS;
    }
}
