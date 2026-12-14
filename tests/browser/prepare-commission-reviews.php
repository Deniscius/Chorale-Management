<?php

// Adds fictional review data to the local browser fixture, never to a persistent service.
use App\Models\ChoirCommission;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

$root = dirname(__DIR__, 2);
$directory = $root.'/storage/framework/testing/accessibility';
$database = $directory.'/review.sqlite';
if (! is_file($database) || ! is_file($directory.'/credentials.json')) {
    throw new RuntimeException('Run tests/browser/prepare.php first.');
}
foreach (['APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => $directory.'/config.php', 'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $database, 'DB_URL' => '', 'DATABASE_URL' => '', 'DATABASE_URL_UNPOOLED' => '',
    'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'MAIL_DELIVERY_ENABLED' => 'false', 'TENANCY_ENABLED' => 'true'] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $database) {
    throw new RuntimeException('Review database isolation failed.');
}
Mail::fake();
Notification::fake();
$admin = User::withoutGlobalScopes()->where('username', 'review-admin')->firstOrFail();
$credentials = json_decode(file_get_contents($directory.'/credentials.json'), true, flags: JSON_THROW_ON_ERROR);
$commission = app(TenantContext::class)->run($admin->tenant_id, function () use ($credentials) {
    $leader = User::firstOrCreate(['username' => 'review-commission-leader'], ['name' => 'Responsable de commission de validation',
        'email' => 'commission-review@example.test', 'password' => $credentials['password'], 'role' => 'choriste', 'is_active' => true]);
    $commission = ChoirCommission::firstOrCreate(['name_key' => 'bilan-validation'], [
        'name' => 'Commission de validation des bilans', 'kind' => 'permanent', 'mission' => 'Documenter les activités réalisées',
        'starts_on' => today()->subYear(), 'module_key' => 'instruments', 'leader_id' => $leader->id,
    ]);
    $commission->update(['leader_id' => $leader->id]);

    return $commission;
});
file_put_contents($directory.'/commission-review.json', json_encode(['commission' => $commission->getRouteKey(), 'owner' => 'review-commission-leader'], JSON_THROW_ON_ERROR));
echo "Local commission journal fixture ready. No mail sent.\n";
