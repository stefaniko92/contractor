<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class InvoiceLogoResolver
{
    public function forUser(User $user): ?string
    {
        $logoPath = $user->userCompany?->company_logo_path ?? $user->logo_path;

        if (is_array($logoPath)) {
            $logoPath = reset($logoPath);
        }

        if (! is_string($logoPath) || blank($logoPath)) {
            return null;
        }

        foreach (['s3', 'local', 'public', 'legacy'] as $diskName) {
            try {
                $disk = $diskName === 'legacy'
                    ? Storage::build(['driver' => 'local', 'root' => storage_path('app')])
                    : Storage::disk($diskName);

                if (! $disk->exists($logoPath)) {
                    continue;
                }

                $contents = $disk->get($logoPath);

                if (! is_string($contents) || $contents === '') {
                    continue;
                }

                $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

                if (is_string($mimeType) && str_starts_with($mimeType, 'image/')) {
                    return 'data:'.$mimeType.';base64,'.base64_encode($contents);
                }
            } catch (\Exception $exception) {
                Log::warning('Invoice logo could not be read', [
                    'user_id' => $user->id,
                    'disk' => $diskName,
                    'exception' => $exception::class,
                ]);
            }
        }

        return null;
    }
}
