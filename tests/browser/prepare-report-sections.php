<?php

// Adds fictional review data to the local browser fixture, never to a persistent service.
use App\Models\ChoirCommission;
use App\Models\LetterheadTemplate;
use App\Models\User;
use App\Services\PrivateFiles;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ReportHeaderFixture;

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
$commission = app(TenantContext::class)->run($admin->tenant_id, function () {
    $commission = ChoirCommission::where('name_key', 'bilan-validation')->firstOrFail();
    $files = app(PrivateFiles::class);
    foreach (['header', 'footer'] as $part) {
        $path = app(TenantContext::class)->path('letterheads/rubrics-fixture/'.$part.'.png');
        $files->storeContents($path, ReportHeaderFixture::png(), 'image/png');
        $paths[$part] = $path;
    }
    LetterheadTemplate::where('status', 'active')->update(['status' => 'replaced']);
    LetterheadTemplate::updateOrCreate(['original_name' => 'rubrics-fixture.pdf'], ['status' => 'active',
        'header_path' => $paths['header'], 'footer_path' => $paths['footer'], 'header_height_mm' => 45, 'footer_height_mm' => 20, 'activated_at' => now()]);

    return $commission;
});
echo "Local report stationery fixture ready. No mail sent.\n";
