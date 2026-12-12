(() => {
    const chat = document.querySelector('[data-support-chat]');
    if (!chat) return;

    const threads = new Map(Array.from(chat.querySelectorAll('[data-support-thread]'),
        thread => [thread.dataset.supportThread, thread]));
    for (const thread of threads.values()) {
        const log = thread.querySelector('[role="log"]');
        log.scrollTop = log.scrollHeight;
    }
    let refreshing = false;

    async function refresh() {
        if (document.hidden || refreshing) return;
        refreshing = true;
        try {
            const response = await fetch(chat.dataset.supportChat, { mode: 'same-origin', redirect: 'error', cache: 'no-store' });
            if (!response.ok) return;
            const updates = new DOMParser().parseFromString(await response.text(), 'text/html');
            let changed = false;
            for (const transcript of updates.querySelectorAll('[data-support-transcript]')) {
                const thread = threads.get(transcript.dataset.supportTranscript);
                const current = thread?.querySelector('[data-support-transcript]');
                if (!current || transcript.dataset.revision === current.dataset.revision) continue;

                const log = current.querySelector('[role="log"]');
                const atBottom = log.scrollHeight - log.clientHeight - log.scrollTop < 40;
                const newMessages = transcript.querySelector('[role="log"]').children;
                const previousCount = log.childElementCount;
                if (newMessages.length > previousCount) {
                    log.append(...Array.from(newMessages).slice(previousCount));
                    if (atBottom) log.scrollTop = log.scrollHeight;
                }
                current.querySelector('header').replaceWith(transcript.querySelector('header'));
                current.dataset.revision = transcript.dataset.revision;
                thread.querySelector('[data-support-reply]').hidden = transcript.dataset.closed === 'true';
                changed = true;
            }
            if (changed) document.dispatchEvent(new Event('matrimony:content-updated'));
        } catch {
            // The existing conversation stays visible while the connection recovers.
        } finally {
            refreshing = false;
        }
    }

    window.setInterval(refresh, 8000);
    document.addEventListener('visibilitychange', refresh);
})();
