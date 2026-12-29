<?php

namespace App\Http\Controllers;

use App\Rules\PersonName;
use App\Rules\ReadableText;
use App\Services\ChurchProjectClient;
use App\Services\ParishLink;
use App\Services\TenantRegistration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class TenantRegistrationController extends Controller
{
    public function create(ChurchProjectClient $churchProject)
    {
        abort_unless(config('tenancy.enabled') && config('tenancy.registration'), 404);

        return view('auth.create-space', ['churchProjectEnabled' => $churchProject->enabled()]);
    }

    public function store(Request $request, TenantRegistration $registration, ChurchProjectClient $churchProject, ParishLink $parish)
    {
        abort_unless(config('tenancy.enabled') && config('tenancy.registration'), 404);
        // Honeypot: reject automated submissions before creating any data.
        if ($request->filled('website')) {
            throw ValidationException::withMessages(['organization' => 'L’inscription n’a pas pu être validée. Réessayez.']);
        }
        $request->merge([
            'organization' => trim(preg_replace('/\\s+/u', ' ', (string) $request->input('organization'))),
            'name' => trim(preg_replace('/\\s+/u', ' ', (string) $request->input('name'))),
            'invitation' => trim((string) $request->input('invitation')) ?: null,
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'username' => mb_strtolower(trim((string) $request->input('username'))),
        ]);
        $data = $request->validate([
            'organization' => [$churchProject->enabled() ? 'required_without:invitation' : 'required', 'nullable', 'string', 'max:120', new ReadableText],
            'invitation' => ['nullable', 'string', 'min:40', 'max:200'],
            'name' => ['required', 'string', 'max:120', new PersonName],
            'username' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9][a-z0-9._-]*$/', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'terms' => ['accepted'],
        ], [
            'organization.required_without' => 'Écrivez le nom de votre chorale, ou le code remis par votre paroisse.',
            'invitation.min' => 'Ce code est incomplet. Copiez-le en entier.',
        ]);
        $linking = $churchProject->enabled() && ! empty($data['invitation']);
        if ($linking) {
            $claim = $parish->claim($data['invitation']);
            $data = [...$data, ...ParishLink::attributes($claim), 'organization' => $claim['choraleNom']];
        }
        try {
            $user = $registration->create($data);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'Cette adresse ou cet identifiant est déjà utilisé.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        if ($linking) {
            $churchProject->consumeInvitation($data['invitation']);
        }

        return redirect()->route('dashboard');
    }
}
