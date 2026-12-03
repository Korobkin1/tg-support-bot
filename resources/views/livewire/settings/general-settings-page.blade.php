<div class="p-6 lg:p-8">

    {{-- Page header --}}
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-text-primary">Основные</h1>
        <p class="mt-1 text-sm text-text-secondary">Общие настройки бота и параметры работы</p>
    </div>

    {{-- Card: Conversation settings — admin only (managers see notifications only) --}}
    @if (auth()->user()?->isAdmin())
    <x-admin.card title="Обращения">
        <form wire:submit="save" novalidate>
            @csrf

            <div class="space-y-5">

                {{-- Group ID --}}
                <x-admin.form-field
                    label="ID группы для приёма сообщений"
                    for="group_id"
                    hint="ID супергруппы Telegram, куда дублируются обращения. Необязательно — оставьте пустым, чтобы работать только в админке."
                    :error="$formErrors['group_id'] ?? null"
                >
                    <input
                        id="group_id"
                        type="text"
                        required
                        wire:model="group_id"
                        maxlength="50"
                        placeholder="-100XXXXXXXXXX"
                        class="block w-full rounded-lg border border-border-light bg-bg-input px-3.5 py-2.5 text-sm text-text-primary placeholder-text-secondary outline-none transition focus:border-accent focus:ring-2 focus:ring-accent/20 @if (!empty($formErrors['group_id'])) border-red-400 @endif"
                    />
                </x-admin.form-field>

                {{-- Topic name template --}}
                <x-admin.form-field
                    label="Шаблон названия топика"
                    for="template_topic_name"
                    hint="Шаблон имени форум-темы в супергруппе Telegram для нового обращения"
                    :error="$formErrors['template_topic_name'] ?? null"
                >
                    <input
                        id="template_topic_name"
                        type="text"
                        wire:model="template_topic_name"
                        maxlength="255"
                        placeholder="Обращение"
                        class="block w-full rounded-lg border border-border-light bg-bg-input px-3.5 py-2.5 text-sm text-text-primary placeholder-text-secondary outline-none transition focus:border-accent focus:ring-2 focus:ring-accent/20 @if (!empty($formErrors['template_topic_name'])) border-red-400 @endif"
                    />
                </x-admin.form-field>

            </div>

            {{-- Action row --}}
            <div class="mt-6 flex justify-end">
                <x-admin.button-primary type="submit">
                    Сохранить
                </x-admin.button-primary>
            </div>

            {{-- Success banner --}}
            @if ($saved)
                <div class="mt-4 flex items-center gap-2 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Настройки сохранены.
                </div>
            @endif

        </form>
    </x-admin.card>
    @endif

    {{-- Card: Notifications and per-user sound preferences --}}
    <x-admin.card title="Оповещения о новых сообщениях" class="mt-6">
        <div
            x-on:notification-sound-choice-updated.window="onSoundChoiceUpdated($event)"
            x-data="{
            vapidPublicKey: @js($vapidPublicKey),
            notifyPermission: (typeof Notification !== 'undefined' ? Notification.permission : 'unsupported'),
            soundEnabled: (localStorage.getItem('tg-support-sound') !== '0'),
            soundChoice: @js($notificationSoundChoice),
            onSoundChoiceUpdated(event) {
                this.soundChoice = event.detail.choice;
                if (window.tgSupportSound) { window.tgSupportSound.refresh(); }
            },
            enableNotifications() {
                if (window.tgSupportSound) { window.tgSupportSound.unlock(); }
                if (typeof Notification === 'undefined') { return; }
                Notification.requestPermission().then(p => {
                    this.notifyPermission = p;
                    if (p === 'granted') { this.subscribePush(); }
                });
            },
            subscribePush() {
                // Push delivery (works even while the device is locked) is a
                // best-effort add-on to the local `Notification` permission
                // above — skip quietly if the SW or VAPID key aren't ready.
                if (!('serviceWorker' in navigator) || !this.vapidPublicKey) { return; }
                navigator.serviceWorker.ready.then((reg) => {
                    if (!reg.pushManager) { return; }
                    reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(this.vapidPublicKey),
                    }).then((sub) => {
                        $wire.savePushSubscription(sub.toJSON());
                    }).catch(() => {});
                });
            },
            setSound(val) {
                this.soundEnabled = val;
                localStorage.setItem('tg-support-sound', val ? '1' : '0');
                if (val) { this.playSound(); }
            },
            playSound() {
                if (window.tgSupportSound) { window.tgSupportSound.unlock(); window.tgSupportSound.playSelected(); }
            },
            saveSoundChoice(value) {
                this.soundChoice = value;
                $wire.setNotificationSoundChoice(value).then(() => {
                    if (window.tgSupportSound) { window.tgSupportSound.refresh(); }
                });
            }
        }">
            <p class="mb-5 text-sm text-text-secondary">
                Приходят даже при заблокированном экране или закрытом приложении (после установки PWA на главный экран). Настройки сохраняются в этом браузере.
            </p>

            <div class="space-y-5">

                {{-- Browser notifications --}}
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-medium text-text-primary">Уведомления в браузере</p>
                        <p class="mt-0.5 text-xs text-text-secondary">Всплывающее уведомление, когда вкладка не в фокусе</p>
                    </div>
                    <div class="shrink-0">
                        <template x-if="notifyPermission === 'granted'">
                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-green-50 px-3 py-2 text-sm font-medium text-green-700">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                Включены
                            </span>
                        </template>
                        <template x-if="notifyPermission === 'denied'">
                            <span class="inline-flex items-center rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-600">Заблокированы в браузере</span>
                        </template>
                        <template x-if="notifyPermission === 'default'">
                            <button type="button" x-on:click="enableNotifications()"
                                class="inline-flex items-center justify-center rounded-lg border border-border-light bg-bg-primary px-5 py-2.5 text-sm font-semibold text-text-primary transition hover:bg-bg-secondary">
                                Включить
                            </button>
                        </template>
                        <template x-if="notifyPermission === 'unsupported'">
                            <span class="text-sm text-text-secondary">Не поддерживается браузером</span>
                        </template>
                    </div>
                </div>

                <div class="h-px bg-border-light"></div>

                {{-- Sound --}}
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-medium text-text-primary">Звуковой сигнал</p>
                        <p class="mt-0.5 text-xs text-text-secondary">Короткий сигнал при новом сообщении в другом чате</p>
                    </div>
                    <div class="flex items-center gap-4 shrink-0">
                        <button type="button" x-show="soundEnabled" x-on:click="playSound()"
                            class="text-xs font-medium text-accent transition hover:underline">Проверить</button>
                        <label class="inline-flex cursor-pointer items-center">
                            <span class="relative">
                                <input type="checkbox" class="peer sr-only" :checked="soundEnabled" x-on:change="setSound($event.target.checked)">
                                <span class="block h-6 w-11 rounded-full bg-border-light transition peer-checked:bg-accent"></span>
                                <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-medium text-text-primary">Звук для вашей учётной записи</p>
                        <p class="mt-0.5 text-xs text-text-secondary">
                            @if($notificationSoundName !== '')
                                Каждый оператор выбирает звук отдельно.
                            @else
                                Серверный звук пока не загружен; будет звучать встроенный.
                            @endif
                        </p>
                    </div>
                    <select x-model="soundChoice" x-on:change="saveSoundChoice($event.target.value)"
                        class="block w-full rounded-lg border border-border-light bg-bg-input px-3.5 py-2.5 text-sm text-text-primary outline-none transition focus:border-accent focus:ring-2 focus:ring-accent/20 sm:max-w-xs">
                        <option value="shared">Загруженный звук сервера</option>
                        <option value="builtin">Встроенный сигнал</option>
                        @if($personalNotificationSoundName !== '')
                            <option value="personal">Мой звук: {{ $personalNotificationSoundName }}</option>
                        @endif
                    </select>
                </div>

                <div class="flex flex-col gap-3 border-t border-border-light pt-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-medium text-text-primary">Ваш личный звук</p>
                        @if($personalNotificationSoundName !== '')
                            <p class="mt-0.5 text-xs text-text-secondary">Загружен: {{ $personalNotificationSoundName }}</p>
                        @else
                            <p class="mt-0.5 text-xs text-text-secondary">Файл хранится на сервере отдельно для вашей учётной записи. MP3, WAV, OGG или M4A, до 5 МБ.</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <input type="file" wire:model="personalNotificationSoundUpload" accept="audio/*"
                            class="block max-w-full text-sm text-text-secondary file:mr-3 file:rounded-lg file:border-0 file:bg-bg-secondary file:px-3 file:py-2 file:text-sm file:font-medium file:text-text-primary" />
                        <button type="button" wire:click="savePersonalNotificationSound" wire:loading.attr="disabled" wire:target="savePersonalNotificationSound,personalNotificationSoundUpload"
                            class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Загрузить мой звук</button>
                        @if($personalNotificationSoundName !== '')
                            <button type="button" wire:click="clearPersonalNotificationSound"
                                class="rounded-lg border border-border-light px-4 py-2 text-sm font-medium text-text-secondary">Удалить мой звук</button>
                        @endif
                    </div>
                    <div wire:loading wire:target="personalNotificationSoundUpload,savePersonalNotificationSound" class="mt-2 text-xs text-text-secondary">Загрузка…</div>
                    @error('personalNotificationSoundUpload') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

            </div>

            @if(auth()->user()?->isAdmin())
                <div class="mt-5 border-t border-border-light pt-5">
                    <p class="text-sm font-medium text-text-primary">Файл звукового сигнала</p>
                    <p class="mt-1 text-xs text-text-secondary">Аудиофайл хранится на сервере и используется у операторов. Форматы MP3, WAV, OGG или M4A, до 5 МБ.</p>
                    @if($notificationSoundName !== '')
                        <p class="mt-2 text-xs text-text-secondary">Сейчас: {{ $notificationSoundName }}</p>
                    @else
                        <p class="mt-2 text-xs text-text-secondary">Используется встроенный сигнал.</p>
                    @endif
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <input type="file" wire:model="notificationSoundUpload" accept="audio/*"
                               class="block max-w-full text-sm text-text-secondary file:mr-3 file:rounded-lg file:border-0 file:bg-bg-secondary file:px-3 file:py-2 file:text-sm file:font-medium file:text-text-primary" />
                        <button type="button" wire:click="saveNotificationSound" wire:loading.attr="disabled" wire:target="saveNotificationSound,notificationSoundUpload"
                                class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Загрузить звук</button>
                        @if($notificationSoundName !== '')
                            <button type="button" wire:click="clearNotificationSound" class="rounded-lg border border-border-light px-4 py-2 text-sm font-medium text-text-secondary">Вернуть встроенный</button>
                        @endif
                    </div>
                    <div wire:loading wire:target="notificationSoundUpload,saveNotificationSound" class="mt-2 text-xs text-text-secondary">Загрузка…</div>
                    @error('notificationSoundUpload') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>
    </x-admin.card>

</div>
