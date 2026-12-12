(() => {
    const viewer = document.querySelector('[data-photo-viewer]');
    if (!viewer || typeof viewer.showModal !== 'function') return;

    const title = viewer.querySelector('h2');
    const stage = viewer.querySelector('[data-photo-stage]');
    const status = viewer.querySelector('[data-photo-status]');
    const image = stage.querySelector('img');
    const zoom = viewer.querySelector('[data-photo-zoom]');
    let request;
    let photoUrl;
    let opener;

    function resetZoom() {
        stage.classList.remove('is-zoomed');
        stage.removeAttribute('tabindex');
        stage.scrollTo(0, 0);
        image.style.removeProperty('width');
        zoom.setAttribute('aria-pressed', 'false');
        zoom.textContent = 'Zoom in';
    }

    function releasePhoto() {
        request?.abort();
        image.hidden = true;
        image.removeAttribute('src');
        if (photoUrl) {
            URL.revokeObjectURL(photoUrl);
            photoUrl = null;
        }
        resetZoom();
        zoom.disabled = true;
    }

    document.querySelectorAll('[data-photo-viewer-link]').forEach(link => {
        link.addEventListener('click', async event => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            event.preventDefault();
            releasePhoto();
            opener = link;
            const description = link.querySelector('img').alt;
            title.textContent = description;
            image.alt = description;
            status.hidden = false;
            status.textContent = 'Loading photo…';
            viewer.showModal();

            request = new AbortController();
            const { signal } = request;
            try {
                const response = await fetch(link.href, { mode: 'same-origin', signal });
                if (!response.ok) throw new Error('Photo unavailable');
                const photo = await response.blob();
                if (signal.aborted || !viewer.open) return;
                photoUrl = URL.createObjectURL(photo);
                image.src = photoUrl;
                await image.decode();
                if (signal.aborted || !viewer.open) return;
                image.hidden = false;
                status.hidden = true;
                zoom.disabled = false;
            } catch {
                if (!signal.aborted && viewer.open) {
                    releasePhoto();
                    status.textContent = 'This photo couldn’t be loaded. Close the viewer and try again.';
                }
            }
        });
    });

    zoom.addEventListener('click', () => {
        if (stage.classList.contains('is-zoomed')) {
            resetZoom();
            return;
        }
        image.style.width = `${image.getBoundingClientRect().width * 2}px`;
        stage.classList.add('is-zoomed');
        stage.tabIndex = 0;
        stage.scrollTo((stage.scrollWidth - stage.clientWidth) / 2, (stage.scrollHeight - stage.clientHeight) / 2);
        zoom.setAttribute('aria-pressed', 'true');
        zoom.textContent = 'Zoom out';
    });

    viewer.addEventListener('click', event => {
        if (event.target === viewer) viewer.close();
    });

    viewer.addEventListener('close', () => {
        if (viewer.open) return;
        releasePhoto();
        opener?.focus({ preventScroll: true });
    });
})();
