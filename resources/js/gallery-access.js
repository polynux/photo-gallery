const CODE_LENGTH = 8;

const form = document.querySelector('[data-access-form]');
const code = form.querySelector('[name="access_code"]');
const password = form.querySelector('[name="password"]');
const notice = document.getElementById('access-notice');
const submit = form.querySelector('[type="submit"]');
const togglePassword = form.querySelector('[data-toggle-password]');
const codeBoxes = Array.from(form.querySelectorAll('[data-code-box]'));
const fields = [code, password].filter(Boolean);

function errorOf(field) {
    return document.getElementById(`${field.id}-error`);
}

function markField(field, message) {
    errorOf(field).textContent = message;
    field.setAttribute('aria-invalid', String(Boolean(message)));
}

/** The real input is transparent and sits over the boxes that show its characters. */
function drawCode() {
    if (! code) {
        return;
    }

    const cleaned = code.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, CODE_LENGTH);

    if (cleaned !== code.value) {
        code.value = cleaned;
    }

    codeBoxes.forEach((box, index) => {
        box.textContent = code.value[index] ?? '';
        box.classList.toggle('is-active', index === Math.min(code.value.length, CODE_LENGTH - 1));
    });
}

function codeProblem() {
    const missing = CODE_LENGTH - code.value.length;

    if (missing === CODE_LENGTH) {
        return 'Saisissez le code reçu avec vos photos.';
    }

    return missing > 0
        ? `Il manque ${missing} caractère${missing > 1 ? 's' : ''} : le code en compte ${CODE_LENGTH}.`
        : '';
}

function validate() {
    if (code) {
        markField(code, codeProblem());
    }

    markField(password, password.value ? '' : 'Saisissez le mot de passe reçu avec vos photos.');

    const firstInvalid = fields.find((field) => field.getAttribute('aria-invalid') === 'true');
    firstInvalid?.focus();

    return ! firstInvalid;
}

/** Rate limited: the button comes back once the delay sent by the server is over. */
function waitBeforeRetry(seconds) {
    const end = Date.now() + seconds * 1000;

    const timer = setInterval(() => {
        const minutes = Math.ceil((end - Date.now()) / 60000);
        const message = minutes > 0
            ? `Trop d’essais. Réessayez dans ${minutes} minute${minutes > 1 ? 's' : ''}.`
            : 'Vous pouvez réessayer.';

        // The notice is announced by screen readers: only touch it when the text changes.
        if (notice.textContent !== message) {
            notice.textContent = message;
        }

        if (minutes <= 0) {
            clearInterval(timer);
            submit.disabled = false;
        }
    }, 1000);
}

fields.forEach((field) => {
    field.addEventListener('input', () => {
        if (field === code) {
            drawCode();
        }

        if (submit.disabled) {
            return;
        }

        notice.textContent = '';
        // A refusal marks both fields: typing in one clears both, but keeps the other field's own message.
        fields
            .filter((other) => other === field || ! errorOf(other).textContent)
            .forEach((other) => markField(other, ''));
    });
});

code?.addEventListener('change', drawCode);

togglePassword.addEventListener('click', () => {
    const reveal = password.type === 'password';

    password.type = reveal ? 'text' : 'password';
    togglePassword.textContent = reveal ? 'Masquer' : 'Afficher';
    password.focus();
});

form.noValidate = true;
form.addEventListener('submit', (event) => {
    notice.textContent = '';

    if (! validate()) {
        event.preventDefault();
    }
});

drawCode();

if (form.dataset.retryAfter) {
    submit.disabled = true;
    waitBeforeRetry(Number(form.dataset.retryAfter));
} else if (notice.textContent) {
    password.focus({ preventScroll: true });
}
