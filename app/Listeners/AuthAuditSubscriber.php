<?php

namespace App\Listeners;

use App\Models\Company;
use App\Models\User;
use App\Services\SystemLogService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Throwable;

class AuthAuditSubscriber
{
    public function __construct(
        protected SystemLogService $systemLog,
    ) {}

    public function handleLogin(Login $event): void
    {
        $this->safeLog(function () use ($event): void {
            /** @var User $user */
            $user = $event->user;
            $company = $this->resolveCompany($user);

            $this->systemLog->log(
                event: 'auth.login',
                description: SystemLogService::resolveActorName($user).' signed in.',
                subject: $user,
                metadata: ['guard' => $event->guard, 'remember' => $event->remember],
                company: $company,
                category: 'auth',
                severity: 'info',
                actor: $user,
            );
        });
    }

    public function handleLogout(Logout $event): void
    {
        $this->safeLog(function () use ($event): void {
            /** @var User|null $user */
            $user = $event->user;
            if (! $user) {
                return;
            }

            $this->systemLog->log(
                event: 'auth.logout',
                description: SystemLogService::resolveActorName($user).' signed out.',
                subject: $user,
                metadata: ['guard' => $event->guard],
                company: $this->resolveCompany($user),
                category: 'auth',
                severity: 'info',
                actor: $user,
            );
        });
    }

    public function handleFailed(Failed $event): void
    {
        $this->safeLog(function () use ($event): void {
            /** @var User|null $user */
            $user = $event->user;
            $email = $event->credentials['email'] ?? $user?->email ?? 'unknown';

            $this->systemLog->log(
                event: 'auth.login_failed',
                description: "Failed login attempt for {$email}.",
                subject: $user,
                metadata: ['email' => $email, 'guard' => $event->guard],
                company: $this->resolveCompany($user),
                category: 'auth',
                severity: 'warning',
                actor: $user,
            );
        });
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->safeLog(function () use ($event): void {
            /** @var User $user */
            $user = $event->user;

            $this->systemLog->log(
                event: 'auth.password_reset',
                description: SystemLogService::resolveActorName($user).' reset their password.',
                subject: $user,
                company: $this->resolveCompany($user),
                category: 'auth',
                severity: 'warning',
                actor: $user,
            );
        });
    }

    public function handleLockout(Lockout $event): void
    {
        $this->safeLog(function () use ($event): void {
            $email = $event->request->input('email', 'unknown');

            $this->systemLog->log(
                event: 'auth.lockout',
                description: "Account temporarily locked out after too many failed attempts ({$email}).",
                metadata: ['email' => $email],
                company: $this->resolveCompany(null),
                request: $event->request,
                category: 'auth',
                severity: 'critical',
            );
        });
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Logout::class => 'handleLogout',
            Failed::class => 'handleFailed',
            PasswordReset::class => 'handlePasswordReset',
            Lockout::class => 'handleLockout',
        ];
    }

    protected function resolveCompany(?User $user): ?Company
    {
        $request = app()->runningInConsole() ? null : request();

        $fromRequest = $request?->attributes->get('company');
        if ($fromRequest instanceof Company) {
            return $fromRequest;
        }

        if ($request) {
            $slug = explode('.', $request->getHost())[0] ?? null;
            if ($slug && ! in_array($slug, ['app', 'www', 'admin', 'localhost'], true)) {
                $bySlug = Company::where('slug', $slug)->first();
                if ($bySlug) {
                    return $bySlug;
                }
            }
        }

        if ($user) {
            $companyId = DB::table('company_users')
                ->where('user_id', $user->getKey())
                ->value('company_id');

            if ($companyId) {
                return Company::find($companyId);
            }
        }

        return null;
    }

    protected function safeLog(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }
}