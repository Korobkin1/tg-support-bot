{{-- Notification audio is served by an authenticated route from private server storage. --}}
<script>
(function () {
    if (window.tgSupportSound) return;

    var audio = new Audio(@json(route('admin.notification-sound')));
    audio.preload = 'auto';

    window.tgSupportSound = {
        unlock: function () { audio.load(); },
        refresh: function () {
            audio.pause();
            audio.currentTime = 0;
            audio.src = @json(route('admin.notification-sound')) + '?v=' + Date.now();
            audio.load();
        },
        playSelected: function () {
            try {
                audio.pause();
                audio.currentTime = 0;
                var playback = audio.play();
                if (playback && typeof playback.catch === 'function') playback.catch(function () {});
            } catch (e) {}
        },
    };
})();
</script>
