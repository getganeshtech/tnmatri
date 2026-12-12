function uploadMemberFile(form, data, progress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.responseType = 'json';
        xhr.timeout = 90000;
        xhr.upload.onprogress = event => {
            if (event.lengthComputable) progress(Math.min(99, Math.floor(event.loaded / event.total * 100)));
        };
        xhr.onload = () => {
            if (xhr.status >= 200 && xhr.status < 300 && xhr.response?.public_id) {
                progress(100);
                resolve();
                return;
            }
            const errors = Object.values(xhr.response?.errors ?? {}).flat();
            reject(new Error(errors[0] ?? xhr.response?.message ?? 'Upload failed. Please try again.'));
        };
        xhr.onerror = xhr.ontimeout = () => reject(new Error('Connection interrupted. Check the result before trying again.'));
        xhr.send(data);
    });
}

document.querySelectorAll('[data-photo-upload], [data-receipt-upload]').forEach(form => {
    const photos = form.hasAttribute('data-photo-upload');
    const field = form.querySelector('input[type=file]');
    const button = form.querySelector('button[type=submit]');
    const status = form.querySelector('[data-upload-status]');
    const results = form.querySelector('[data-upload-results]');
    if (photos) {
        field.addEventListener('change', () => {
            status.textContent = '';
            const files = [...field.files];
            results.replaceChildren(...files.map(file => {
                const row = document.createElement('p');
                row.textContent = file.name;
                return row;
            }));
        });
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        const files = [...field.files];
        const remaining = photos ? Number(form.dataset.photoUpload) : 1;
        status.textContent = '';
        if (!files.length || files.length > remaining || files.some(file => file.size > 4 * 1024 * 1024)) {
            status.textContent = 'Select up to ' + remaining + ' image(s) of 4 MB or less each.';
            return;
        }

        const data = new FormData(form);
        if (photos) data.delete(field.name);
        button.disabled = field.disabled = true;
        results.replaceChildren();
        let successful = 0;
        for (const file of files) {
            const row = document.createElement('p');
            const bar = document.createElement('progress');
            const label = document.createElement('span');
            bar.max = 100;
            bar.value = 0;
            bar.setAttribute('aria-label', file.name);
            label.textContent = file.name + ' · 0%';
            row.append(label, document.createElement('br'), bar);
            results.append(row);
            data.set(photos ? 'image' : field.name, file);
            try {
                await uploadMemberFile(form, data, percent => {
                    bar.value = percent;
                    label.textContent = file.name + ' · ' + percent + '%';
                });
                successful++;
            } catch (error) {
                label.textContent = photos ? file.name + ' · ' + error.message : error.message;
                row.classList.add('upload-failed');
                bar.hidden = true;
                if (!photos) row.setAttribute('role', 'alert');
            }
        }

        if (photos) {
            form.dataset.photoUpload = remaining - successful;
            field.value = '';
            status.textContent = successful + ' of ' + files.length + ' uploaded.';
            if (successful) {
                try {
                    const response = await fetch(window.location.href, {cache: 'no-store'});
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const gallery = page.querySelector('[data-photo-gallery]');
                    const slots = page.querySelector('[data-photo-slots]');
                    if (!response.ok || !gallery || !slots) throw new Error('Gallery unavailable');
                    document.querySelector('[data-photo-gallery]').replaceWith(gallery);
                    document.querySelector('[data-photo-slots]').textContent = slots.textContent;
                    form.dataset.photoUpload = Number(slots.textContent);
                } catch {
                    status.textContent += ' Refresh the page to update your gallery.';
                }
            }
            field.disabled = button.disabled = Number(form.dataset.photoUpload) === 0;
        } else if (successful) {
            results.replaceChildren();
            status.textContent = 'Payment details submitted for review.';
            form.querySelector('[data-payment-result]').showModal();
        } else {
            field.disabled = button.disabled = false;
        }
    });
});
