const CODE_LENGTH = 8;

const form = document.querySelector('[data-access-form]');
const code = form.querySelector('[name="access_code"]');
const password = form.querySelector('[name="password"]');
const notice = document.getElementById('access-notice');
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

    code.value = code.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, CODE_LENGTH);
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

fields.forEach((field) => {
    field.addEventListener('input', () => {
        drawCode();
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
    togglePassword.setAttribute('aria-pressed', String(reveal));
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

if (notice.textContent) {
    password.focus({ preventScroll: true });
}
