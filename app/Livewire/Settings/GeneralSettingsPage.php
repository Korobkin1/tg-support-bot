<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Models\PushSubscription;
use App\Modules\Admin\Services\WebhookRegistrationService;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Custom Livewire full-page component for the «Основные» settings screen.
 *
 * Manages:
 *   - telegram.template_topic_name — Telegram forum topic name template
 *   - telegram.group_id            — Telegram supergroup ID for receiving messages
 *
 * Reads and writes via SettingsService (DB → config() fallback, cache-backed).
 * Access: admins see and edit the «Обращения» config card; managers may open
 * this screen too but only see the «Оповещения о новых сообщениях» card —
 * the config form is hidden in the view and save() refuses non-admins.
 * Layout: custom dark-sidebar admin layout (layouts.admin-settings).
 */
#[Layout('layouts.admin-settings')]
class GeneralSettingsPage extends Component
{
    use WithFileUploads;

    /** @var string|null Telegram forum topic name template */
    public ?string $template_topic_name = null;

    /** @var string|null Telegram supergroup ID for receiving messages (e.g. -100XXXXXXXXXX) */
    public ?string $group_id = null;

    /** @var bool Show success banner */
    public bool $saved = false;

    /** @var array<string, string> */
    public array $formErrors = [];

    /** @var string VAPID public key for Web Push subscription (empty when not yet generated) */
    public string $vapidPublicKey = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $notificationSoundUpload = null;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $personalNotificationSoundUpload = null;

    public string $notificationSoundName = '';

    public string $personalNotificationSoundName = '';

    /** @var string Per-user notification sound choice: personal, shared, or built-in. */
    public string $notificationSoundChoice = 'shared';

    /**
     * Load current values from SettingsService on mount.
     */
    public function mount(SettingsService $settings): void
    {
        $this->template_topic_name = (string) ($settings->get('telegram.template_topic_name') ?? '');
        $this->group_id = (string) ($settings->get('telegram.group_id') ?? '');
        $this->vapidPublicKey = (string) ($settings->get('webpush.vapid_public_key') ?? '');
        $this->notificationSoundName = (string) ($settings->get('notifications.sound_name') ?? '');
        $user = Auth::user();
        $this->personalNotificationSoundName = (string) ($user?->notification_sound_name ?? '');
        $this->notificationSoundChoice = in_array($user?->notification_sound, ['builtin', 'personal'], true)
            ? $user->notification_sound
            : 'shared';
    }

    /** Save the current operator's sound choice without changing other users' preference. */
    public function setNotificationSoundChoice(string $choice): void
    {
        if (! in_array($choice, ['shared', 'builtin', 'personal'], true)) {
            return;
        }

        $user = Auth::user();
        if ($user === null || ($choice === 'personal' && empty($user->notification_sound_path))) {
            return;
        }

        $user->forceFill(['notification_sound' => $choice])->save();
        $this->notificationSoundChoice = $choice;
    }

    /** Store a notification sound privately for the signed-in operator. */
    public function savePersonalNotificationSound(): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $this->validate([
            'personalNotificationSoundUpload' => ['required', 'file', 'mimes:mp3,wav,ogg,m4a', 'max:5120'],
        ]);

        $directory = 'notification-sounds/users/' . $user->id;
        $filename = Str::uuid() . '.' . ($this->personalNotificationSoundUpload->guessExtension() ?: 'mp3');
        $path = $this->personalNotificationSoundUpload->storeAs($directory, $filename, 'local');

        if ($path === false) {
            $this->addError('personalNotificationSoundUpload', 'Не удалось сохранить аудиофайл.');

            return;
        }

        $oldPath = (string) ($user->notification_sound_path ?? '');
        $originalName = $this->personalNotificationSoundUpload->getClientOriginalName();
        $user->forceFill([
            'notification_sound' => 'personal',
            'notification_sound_path' => $path,
            'notification_sound_name' => $originalName,
        ])->save();

        if (str_starts_with($oldPath, $directory . '/')) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->personalNotificationSoundName = $originalName;
        $this->notificationSoundChoice = 'personal';
        $this->personalNotificationSoundUpload = null;
        $this->dispatch('notification-sound-choice-updated', choice: 'personal');
    }

    /** Delete this operator's custom file and fall back to the shared sound. */
    public function clearPersonalNotificationSound(): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $oldPath = (string) ($user->notification_sound_path ?? '');
        $directory = 'notification-sounds/users/' . $user->id;
        $choice = $user->notification_sound === 'personal' ? 'shared' : $user->notification_sound;

        $user->forceFill([
            'notification_sound' => $choice,
            'notification_sound_path' => null,
            'notification_sound_name' => null,
        ])->save();

        if (str_starts_with($oldPath, $directory . '/')) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->personalNotificationSoundName = '';
        $this->notificationSoundChoice = $choice === 'builtin' ? 'builtin' : 'shared';
        $this->dispatch('notification-sound-choice-updated', choice: $this->notificationSoundChoice);
    }

    /**
     * Save the form values via SettingsService.
     */
    public function save(SettingsService $settings): void
    {
        /**
         * The «Обращения» config form is admin-only; managers only see the
         * notifications card. Refuse a crafted save from a non-admin.
         */
        if (! Auth::user()?->isAdmin()) {
            return;
        }

        $this->formErrors = [];
        $this->saved = false;

        /**
         * Normalize: a pasted group ID often carries leading/trailing whitespace,
         * which would make getChat fail even for a correct ID.
         */
        $this->group_id = trim((string) ($this->group_id ?? ''));

        if (strlen((string) $this->template_topic_name) > 255) {
            $this->formErrors['template_topic_name'] = 'Максимальная длина — 255 символов.';
        }

        /**
         * Optional: the Telegram supergroup is an addition. Empty group_id means
         * admin-panel-only (no group mirroring). Validate length only when filled.
         */
        if (strlen((string) $this->group_id) > 50) {
            $this->formErrors['group_id'] = 'Максимальная длина — 50 символов.';
        }

        if (! empty($this->formErrors)) {
            return;
        }

        /**
         * Verify-before-save for the group. When a group ID is provided, check
         * (1) the Telegram integration works (valid bot token), (2) the bot is
         * a member of that group, and (3) the bot has administrator rights
         * there. Nothing is persisted on failure.
         */
        if (trim((string) $this->group_id) !== '') {
            $token = (string) ($settings->get('telegram.token') ?? '');

            if ($token === '') {
                $this->formErrors['group_id'] = 'Сначала настройте токен Telegram-бота в «Интеграции → Telegram».';

                return;
            }

            $verify = app(WebhookRegistrationService::class)->verifyTelegram($token, $this->group_id);

            if (! $verify['success']) {
                $this->formErrors['group_id'] = $verify['message'];

                return;
            }
        }

        $settings->set('telegram.template_topic_name', $this->template_topic_name ?? '');
        $settings->set('telegram.group_id', $this->group_id ?? '');

        $this->saved = true;
    }

    /** Store the shared notification sound on the server for every operator. */
    public function saveNotificationSound(SettingsService $settings): void
    {
        if (! Auth::user()?->isAdmin()) {
            return;
        }

        $this->validate([
            'notificationSoundUpload' => ['required', 'file', 'mimes:mp3,wav,ogg,m4a', 'max:5120'],
        ]);

        $oldPath = (string) ($settings->get('notifications.sound_path') ?? '');
        $extension = $this->notificationSoundUpload->guessExtension() ?: 'mp3';
        $filename = Str::uuid() . '.' . $extension;
        $path = $this->notificationSoundUpload->storeAs('notification-sounds', $filename, 'local');

        if ($path === false) {
            $this->addError('notificationSoundUpload', 'Не удалось сохранить аудиофайл.');
            return;
        }

        $originalName = $this->notificationSoundUpload->getClientOriginalName();
        $settings->set('notifications.sound_path', $path);
        $settings->set('notifications.sound_name', $originalName);
        if (str_starts_with($oldPath, 'notification-sounds/')) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->notificationSoundName = $originalName;
        $this->notificationSoundUpload = null;
        $this->saved = true;
    }

    /** Revert to the built-in server sound. */
    public function clearNotificationSound(SettingsService $settings): void
    {
        if (! Auth::user()?->isAdmin()) {
            return;
        }

        $oldPath = (string) ($settings->get('notifications.sound_path') ?? '');
        $settings->forget('notifications.sound_path');
        $settings->forget('notifications.sound_name');
        if (str_starts_with($oldPath, 'notification-sounds/')) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->notificationSoundName = '';
        $this->saved = true;
    }

    /**
     * Persist a browser's Web Push subscription (from `PushManager.subscribe()`,
     * called client-side after `Notification.requestPermission()` resolves to
     * "granted"). Upserted by `endpoint` so re-subscribing the same browser
     * updates its keys instead of creating a duplicate row.
     *
     * @param array{endpoint?: string, keys?: array{p256dh?: string, auth?: string}} $subscription
     *
     * @return void
     */
    public function savePushSubscription(array $subscription): void
    {
        $endpoint = (string) ($subscription['endpoint'] ?? '');
        $publicKey = (string) ($subscription['keys']['p256dh'] ?? '');
        $authToken = (string) ($subscription['keys']['auth'] ?? '');

        if ($endpoint === '' || $publicKey === '' || $authToken === '' || Auth::id() === null) {
            return;
        }

        PushSubscription::updateOrCreate(
            ['endpoint' => $endpoint],
            [
                'user_id' => Auth::id(),
                'public_key' => $publicKey,
                'auth_token' => $authToken,
            ]
        );
    }

    /**
     * Render the component view.
     *
     * @return \Illuminate\View\View
     */
    public function render(): \Illuminate\View\View
    {
        return view('livewire.settings.general-settings-page');
    }
}
