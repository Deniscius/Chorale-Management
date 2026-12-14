<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Http\Middleware\AuthenticateChoraleSession;
use App\Http\Middleware\EnsureModuleAccess;
use App\Mail\Transport\BrevoApiTransport;
use App\Models\Account;
use App\Models\Activity;
use App\Models\ActivityParticipant;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRule;
use App\Models\Budget;
use App\Models\ChoirCommission;
use App\Models\CommissionTeam;
use App\Models\Contribution;
use App\Models\Document;
use App\Models\Donation;
use App\Models\FinancialType;
use App\Models\LetterheadTemplate;
use App\Models\Member;
use App\Models\MemberExpense;
use App\Models\MemberInvitation;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\RehearsalAttendance;
use App\Models\RehearsalRhythm;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VoiceResource;
use App\Notifications\PlatformReminderNotification;
use App\Observers\AuditObserver;
use App\Observers\PersonalInformationObserver;
use App\Services\Ai\AiClient;
use App\Services\Ai\NullAiClient;
use App\Services\Ai\OllamaClient;
use App\Services\Ai\OpenRouterClient;
use App\Services\ChoraleAssistant;
use App\Services\ChoraleIdentity;
use App\Services\CommissionAccess;
use App\Services\CommissionReportAccess;
use App\Services\FinancialCatalog;
use App\Services\MailConfiguration;
use App\Services\ManagementYearContext;
use App\Services\PrivateFiles;
use App\Services\SettingsStore;
use App\Services\Sms\D7SmsSender;
use App\Services\Sms\HttpSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantPresenceVerifier;
use App\Tenancy\TenantUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(CommissionAccess::class);
        $this->app->scoped(PrivateFiles::class);
        $this->app->extend('validation.presence', fn ($verifier, $app) => new TenantPresenceVerifier($app['db']));
        // Passerelle SMS : l'implémentation dépend de l'environnement.
        $this->app->bind(
            SmsSender::class,
            fn () => match (config('chorale.reminders.sms_driver')) {
                'http' => new HttpSmsSender,
                'd7' => new D7SmsSender,
                default => new LogSmsSender,
            }
        );

        // Fournisseur IA : remplacé par un client inactif si l'IA est éteinte.
        $this->app->bind(AiClient::class, function () {
            if (! config('ai.enabled')) {
                return new NullAiClient;
            }

            return match (config('ai.provider')) {
                'ollama' => new OllamaClient,
                default => new OpenRouterClient,
            };
        });

        $this->app->singleton(ChoraleAssistant::class);

        // Paramètres : une seule lecture de cache par requête.
        $this->app->scoped(SettingsStore::class);
        $this->app->singleton(FinancialCatalog::class);

        // Identité de la chorale : une instance par requête (valeurs mémorisées).
        $this->app->scoped(ChoraleIdentity::class);
        $this->app->scoped(ManagementYearContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(MessageSending::class, function (): void {
            if (app()->isProduction()) {
                app(MailConfiguration::class)->assertReady();
            }
        });
        Event::listen(NotificationSent::class, function ($event): void {
            $notification = $event->notification;
            if (! $notification instanceof PlatformReminderNotification || ! $notification->dispatchId) {
                return;
            }
            $query = NotificationDispatch::query()->whereKey($notification->dispatchId)->where('user_id', $event->notifiable->id);
            if ($event->channel === 'database') {
                $query->update(['notified_at' => now()]);
            } elseif ($event->channel === 'mail' && $event->response !== null) {
                $query->update(['mail_status' => 'accepted', 'mail_notified_at' => now()]);
            }
        });
        Mail::extend('brevo', fn (array $config) => new BrevoApiTransport($config['key'] ?? null));
        Auth::provider('tenant-eloquent', fn ($app, $config) => new TenantUserProvider($app['hash'], $config['model']));
        foreach (['mail', 'sms', 'application'] as $channel) {
            RateLimiter::for('reminder-'.$channel,
                fn () => Limit::perMinute(60)->by(app(TenantContext::class)->key('reminder-'.$channel)));
        }
        // Livewire fournit Alpine : on l'injecte sur toutes les pages (même sans
        // composant Livewire) pour que les interactions x-data de la coque restent actives.
        app('livewire')->forceAssetInjection();
        Livewire::addPersistentMiddleware([EnsureModuleAccess::class, AuthenticateChoraleSession::class]);
        foreach ([Account::class, MemberExpense::class, FinancialType::class, MemberInvitation::class, CommissionTeam::class, User::class, Document::class, Donation::class, Contribution::class, Budget::class, Transaction::class, Reminder::class, RehearsalRhythm::class, LetterheadTemplate::class, VoiceResource::class, AttendanceRule::class, AttendanceIncident::class, Rehearsal::class, RehearsalAttendance::class, Activity::class, ActivityParticipant::class] as $model) {
            $model::observe(AuditObserver::class);
        }

        // Bonne pratique : le chargement paresseux des relations est interdit
        // hors production. Une requête N+1 provoque désormais une exception
        // explicite en développement et dans les tests, au lieu de dégrader
        // silencieusement les performances.
        Model::preventLazyLoading(! $this->app->isProduction());

        Member::observe(PersonalInformationObserver::class);
        User::observe(PersonalInformationObserver::class);
        ChoirCommission::observe(AuditObserver::class);

        // L'administrateur contourne toutes les vérifications de rôle.
        Gate::before(function (User $user, string $ability) {
            if ($ability === 'manage-commissions') {
                return in_array($user->role, [UserRole::Admin, UserRole::Directeur], true);
            }
            if ($user->role === UserRole::Admin) {
                return true;
            }

            return null;
        });

        // Lecture d'un module fonctionnel.
        Gate::define('view-module', fn (User $user, string $module) => $user->canAccessModule($module));

        // Écriture dans un module fonctionnel.
        Gate::define('manage-module', fn (User $user, string $module) => $user->canManageModule($module));

        Gate::define('manage-onboarding', fn (User $user) => in_array($user->role, [UserRole::Admin, UserRole::Directeur, UserRole::CommissionSuivieFormation], true));

        Gate::define('manage-commission-review', fn (User $user, ChoirCommission $commission) => app(CommissionReportAccess::class)->allows($user, $commission));

        Gate::define('manage-commissions', fn (User $user) => in_array($user->role, [UserRole::Admin, UserRole::Directeur], true));

        // Gestion des comptes utilisateurs : administrateur uniquement.
        Gate::define('manage-users', fn (User $user) => $user->role === UserRole::Admin);

        // Paramètres de l'application (identité de la chorale) : administrateur uniquement.
        Gate::define('manage-settings', fn (User $user) => $user->role === UserRole::Admin);

        Gate::define('manage-communications', fn (User $user) => $user->canManageModule(UserRole::MODULE_ACTIVITES)
            || $user->canManageModule(UserRole::MODULE_COURRIERS));

        Gate::define('view-attendance', fn (User $user) => in_array($user->role, [
            UserRole::Directeur, UserRole::Secretaire, UserRole::CommissionLiturgique,
            UserRole::CommissionSuivieFormation,
        ], true));
        Gate::define('manage-attendance', fn (User $user) => in_array($user->role, [
            UserRole::Directeur, UserRole::Secretaire, UserRole::CommissionLiturgique,
            UserRole::CommissionSuivieFormation,
        ], true));
        Gate::define('finalize-attendance', fn (User $user) => in_array($user->role, [
            UserRole::Directeur, UserRole::Secretaire,
        ], true));
        Gate::define('view-attendance-finance', fn (User $user) => in_array($user->role, [
            UserRole::Directeur, UserRole::Tresorier,
        ], true));
        Gate::define('manage-attendance-finance', fn (User $user) => in_array($user->role, [
            UserRole::Directeur, UserRole::Tresorier,
        ], true));
        Gate::define('configure-attendance-finance', fn (User $user) => $user->role === UserRole::Directeur);

        Gate::define('view-member-dossier', fn (User $user, Member $member) => (int) $user->tenant_id === (int) $member->tenant_id && ($user->member_id === $member->id || in_array($user->role, [
            UserRole::Directeur, UserRole::Secretaire, UserRole::Tresorier,
        ], true)));

        Gate::define('view-member-attendance', fn (User $user, Member $member) => (int) $user->tenant_id === (int) $member->tenant_id && ($user->member_id === $member->id || in_array($user->role, [
            UserRole::Directeur, UserRole::Secretaire, UserRole::Tresorier,
            UserRole::CommissionLiturgique, UserRole::CommissionSuivieFormation,
        ], true)));

        Gate::define('view-member-finance', fn (User $user, Member $member) => (int) $user->tenant_id === (int) $member->tenant_id && ($user->member_id === $member->id || in_array($user->role, [
            UserRole::Directeur, UserRole::Tresorier,
        ], true)));
    }
}
