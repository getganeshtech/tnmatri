(() => {
    const panel = document.querySelector('[data-profile-share]');
    if (!panel) return;

    const input = panel.querySelector('input');
    const status = panel.querySelector('[role="status"]');
    const copy = panel.querySelector('[data-profile-copy]');
    const share = panel.querySelector('[data-profile-native-share]');

    copy.hidden = false;
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(input.value);
            status.textContent = 'Link copied. Paste it into an Instagram message.';
        } catch {
            input.focus();
            input.select();
            status.textContent = 'Copy the selected link and paste it into Instagram.';
        }
    });

    if (typeof navigator.share === 'function') {
        share.hidden = false;
        share.addEventListener('click', async () => {
            try {
                await navigator.share({ title: 'Matrimony profile', url: input.value });
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = 'You can copy the public profile link above.';
            }
        });
    }
})();
