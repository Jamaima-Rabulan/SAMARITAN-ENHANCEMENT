<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetEditorPassword extends Command
{
    protected $signature = 'samaritan:reset-editor-password {email}';

    protected $description = 'Reset an existing editor password interactively';

    public function handle(): int
    {
        $editor = User::where('email', $this->argument('email'))->first();

        if (! $editor || ! $editor->can_manage_articles) {
            $this->error('Editor account not found.');

            return self::FAILURE;
        }

        $password = $this->secret('Enter a new password');
        $confirmation = $this->secret('Enter the same password again');

        if (! is_string($password) || strlen($password) < 12) {
            $this->error('Use at least 12 characters.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->error('Passwords do not match. Run the command again.');

            return self::FAILURE;
        }

        $editor->password = Hash::make($password);
        $editor->saveOrFail();

        if (! Hash::check($password, $editor->fresh()->password)) {
            $this->error('Saved password verification failed.');

            return self::FAILURE;
        }

        $editor->tokens()->delete();

        $this->info('Password saved and verified. Previous tokens revoked.');

        return self::SUCCESS;
    }
}
