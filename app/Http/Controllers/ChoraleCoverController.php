<?php

namespace App\Http\Controllers;

use App\Services\ChoraleIdentity;
use App\Services\PrivateFiles;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Serves the group picture to signed-in members of this choir only: it may show children. */
final class ChoraleCoverController extends Controller
{
    public function __invoke(Request $request, ChoraleIdentity $identity, PrivateFiles $files): Response
    {
        $tenant = $request->query('tenant');
        abort_if($tenant !== null && (! is_string($tenant) || ! ctype_digit($tenant) || (int) $tenant !== app(TenantContext::class)->id()), 404);
        $path = $identity->coverPath();
        abort_if($path === null, 404);

        return $files->response($path, basename($path), true, null, ['Cache-Control' => 'private, no-store', 'Vary' => 'Cookie']);
    }
}
