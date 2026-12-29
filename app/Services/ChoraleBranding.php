<?php

namespace App\Services;

use App\Models\Setting;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

final class ChoraleBranding
{
    public function save(array $values, ?UploadedFile $logo = null): void
    {
        $previous = Setting::get(ChoraleIdentity::KEY_LOGO_PATH);
        $stored = null;
        try {
            if ($logo) {
                try {
                    $stored = app(PrivateFiles::class)->store($logo, app(TenantContext::class)->path('chorale'));
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['logo' => $e->errors()['file'] ?? 'Le logo n’a pas pu être enregistré.']);
                } catch (FilesystemException $e) {
                    throw ValidationException::withMessages(['logo' => 'Le logo n’a pas pu être enregistré. Réessayez.']);
                }
                if (! $stored) {
                    throw ValidationException::withMessages(['logo' => 'Le logo n’a pas pu être enregistré. Réessayez.']);
                }
                $values[ChoraleIdentity::KEY_LOGO_PATH] = $stored;
            }
            DB::transaction(function () use ($values, $stored, $previous) {
                Setting::setMany($values);
                if ($stored && $previous && $stored !== $previous) {
                    $this->removeAfterCommit($previous);
                }
            });
        } catch (Throwable $e) {
            if ($stored) {
                $this->remove($stored);
            }
            app(SettingsStore::class)->flush();
            throw $e;
        }
    }

    public function saveCover(UploadedFile $cover): void
    {
        $previous = Setting::get(ChoraleIdentity::KEY_COVER_PATH);
        try {
            $stored = app(PrivateFiles::class)->store($cover, app(TenantContext::class)->path('chorale'));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['cover' => $e->errors()['file'] ?? 'La photo n’a pas pu être enregistrée.']);
        } catch (FilesystemException $e) {
            throw ValidationException::withMessages(['cover' => 'La photo n’a pas pu être enregistrée. Réessayez.']);
        }
        try {
            DB::transaction(function () use ($stored, $previous) {
                Setting::set(ChoraleIdentity::KEY_COVER_PATH, $stored);
                if ($previous && $previous !== $stored) {
                    $this->removeAfterCommit($previous);
                }
            });
        } catch (Throwable $e) {
            $this->remove($stored);
            app(SettingsStore::class)->flush();
            throw $e;
        }
    }

    public function removeCover(): void
    {
        $this->forgetFile(ChoraleIdentity::KEY_COVER_PATH);
    }

    public function removeLogo(): void
    {
        $this->forgetFile(ChoraleIdentity::KEY_LOGO_PATH);
    }

    private function forgetFile(string $key): void
    {
        $previous = Setting::get($key);
        DB::transaction(function () use ($key, $previous) {
            Setting::set($key, null);
            if ($previous) {
                $this->removeAfterCommit($previous);
            }
        });
    }

    private function removeAfterCommit(string $path): void
    {
        DB::afterCommit(fn () => $this->remove($path));
    }

    private function remove(string $path): void
    {
        $failed = false;
        try {
            $failed = ! app(PrivateFiles::class)->delete($path);
        } catch (Throwable $e) {
            $failed = true;
        }
        if ($failed) {
            try {
                Log::warning('Nettoyage de logo à reprendre.');
            } catch (Throwable $e) {
                // Post-commit cleanup must not undo a successfully stored logo.
            }
        }
    }
}
