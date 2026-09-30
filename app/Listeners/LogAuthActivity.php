<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class LogAuthActivity
{
    public function handleLogin(Login $event): void
    {
        AuditLog::record('login', "Login: {$event->user->name}", $event->user, userId: $event->user->getAuthIdentifier());
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user) {
            AuditLog::record('logout', "Logout: {$event->user->name}", $event->user, userId: $event->user->getAuthIdentifier());
        }
    }

    public function handleFailed(Failed $event): void
    {
        $email = mb_substr((string) ($event->credentials['email'] ?? ''), 0, 100);
        // The user when the email exists (wrong password), so repeated attempts on one account stand out
        $user = $event->user instanceof User ? $event->user : null;
        AuditLog::record('login_failed', "Login gagal untuk email {$email}", $user, userId: null);
    }

    public function subscribe($events): array
    {
        return [
            Login::class => 'handleLogin',
            Logout::class => 'handleLogout',
            Failed::class => 'handleFailed',
        ];
    }
}
