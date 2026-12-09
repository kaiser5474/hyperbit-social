// Styled replacement for window.confirm() on forms.
// Usage: <form data-confirm="Message" data-confirm-title="Title"
//              data-confirm-button="Delete" data-confirm-cancel="Keep it">
export function initConfirmDialog() {
    const dialog = document.getElementById('confirm-dialog');

    if (!dialog) {
        return;
    }

    const backdrop = dialog.querySelector('[data-confirm-backdrop]');
    const panel = dialog.querySelector('[data-confirm-panel]');
    const title = dialog.querySelector('[data-confirm-title-text]');
    const message = dialog.querySelector('[data-confirm-message]');
    const accept = dialog.querySelector('[data-confirm-accept]');
    const cancel = dialog.querySelector('[data-confirm-cancel]');
    const defaultTitle = title.textContent;

    let pendingForm = null;
    let pendingSubmitter = null;
    let lastFocus = null;

    const open = (form, submitter) => {
        pendingForm = form;
        pendingSubmitter = submitter;
        lastFocus = document.activeElement;

        title.textContent = form.dataset.confirmTitle || defaultTitle;
        message.textContent = form.dataset.confirm || '';
        accept.textContent = form.dataset.confirmButton || accept.dataset.defaultLabel;
        cancel.textContent = form.dataset.confirmCancel || cancel.dataset.defaultLabel;

        dialog.classList.remove('hidden');
        dialog.classList.add('flex');
        document.body.style.overflow = 'hidden';

        requestAnimationFrame(() => {
            backdrop.classList.remove('opacity-0');
            panel.classList.remove('opacity-0', 'scale-95');
        });

        cancel.focus();
    };

    const close = () => {
        backdrop.classList.add('opacity-0');
        panel.classList.add('opacity-0', 'scale-95');
        document.body.style.overflow = '';

        setTimeout(() => {
            dialog.classList.add('hidden');
            dialog.classList.remove('flex');
        }, 150);

        pendingForm = null;
        pendingSubmitter = null;
        lastFocus?.focus?.();
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
            return;
        }

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;

            return;
        }

        event.preventDefault();
        open(form, event.submitter);
    }, true);

    accept.addEventListener('click', () => {
        const form = pendingForm;
        const submitter = pendingSubmitter;

        if (!form) {
            return;
        }

        accept.disabled = true;
        form.dataset.confirmed = '1';
        close();

        if (form.requestSubmit) {
            form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
        } else {
            form.submit();
        }

        accept.disabled = false;
    });

    cancel.addEventListener('click', close);
    backdrop.addEventListener('click', close);

    document.addEventListener('keydown', (event) => {
        if (dialog.classList.contains('hidden')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Tab') {
            // Keep focus inside the dialog.
            const items = [cancel, accept];
            const index = items.indexOf(document.activeElement);
            event.preventDefault();
            items[(index + (event.shiftKey ? items.length - 1 : 1)) % items.length].focus();
        }
    });
}
