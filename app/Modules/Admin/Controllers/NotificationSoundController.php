<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers;

use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class NotificationSoundController
{
    public function __invoke(SettingsService $settings): Response
    {
        if (request()->user()?->notification_sound !== 'shared') {
            return redirect()->to(asset('sounds/notification.wav'));
        }

        $path = (string) ($settings->get('notifications.sound_path') ?? '');

        if (! preg_match('/^notification-sounds\/[A-Za-z0-9._-]+$/', $path) || ! Storage::disk('local')->exists($path)) {
            return redirect()->to(asset('sounds/notification.wav'));
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'wav' => 'audio/wav',
            'ogg' => 'audio/ogg',
            'm4a' => 'audio/mp4',
            default => 'audio/mpeg',
        };

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
