(() => {
    document.querySelectorAll('[data-notification-menu]').forEach((menu) => {
        const badge = menu.querySelector('[data-notification-badge]');
        const errorMessage = menu.querySelector('[data-notification-error]');
        let markingRead = false;
        let read = !badge;

        menu.addEventListener('toggle', async () => {
            if (!menu.open || read || markingRead) return;
            markingRead = true;
            if (errorMessage) {
                errorMessage.hidden = true;
                errorMessage.textContent = '';
            }

            try {
                const body = new URLSearchParams({
                    csrf: menu.dataset.csrf || '',
                    through_id: menu.dataset.throughId || '0'
                });
                const response = await fetch(menu.dataset.readUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body: body.toString()
                });
                if (!response.ok) throw new Error('Could not save notification status.');
                const result = await response.json();
                if (!result.ok) throw new Error('Could not save notification status.');

                if (badge) badge.remove();
                read = true;
            } catch (error) {
                if (errorMessage) {
                    errorMessage.textContent = error.message || 'Could not save notification status. Please refresh and try again.';
                    errorMessage.hidden = false;
                }
            } finally {
                markingRead = false;
            }
        });
    });
})();
