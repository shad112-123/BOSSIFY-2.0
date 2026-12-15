(() => {
    const form = document.getElementById('loginForm');
    const email = document.getElementById('correo');
    const password = document.getElementById('password');
    const toggle = document.getElementById('togglePassword');
    const submit = document.getElementById('submitButton');
    const alertBox = document.getElementById('clientAlert');
    const remember = document.getElementById('rememberVisual');

    const emailWrap = document.getElementById('emailWrap');
    const passwordWrap = document.getElementById('passwordWrap');

    // Recordar únicamente el correo en este navegador; nunca la contraseña.
    try {
        const savedEmail = localStorage.getItem('bossify_login_email');
        if (savedEmail) {
            email.value = savedEmail;
            remember.checked = true;
        }
    } catch (_) {}

    remember.addEventListener('change', () => {
        try {
            if (remember.checked && email.value.trim()) {
                localStorage.setItem('bossify_login_email', email.value.trim());
            } else {
                localStorage.removeItem('bossify_login_email');
            }
        } catch (_) {}
    });

    email.addEventListener('input', () => {
        emailWrap.classList.remove('invalid', 'valid');
        document.getElementById('emailError').textContent = '';
        alertBox.style.display = 'none';
        if (email.value.trim() && email.checkValidity()) emailWrap.classList.add('valid');
        if (remember.checked) {
            try { localStorage.setItem('bossify_login_email', email.value.trim()); } catch (_) {}
        }
    });

    password.addEventListener('input', () => {
        passwordWrap.classList.remove('invalid');
        document.getElementById('passwordError').textContent = '';
        alertBox.style.display = 'none';
    });

    toggle.addEventListener('click', () => {
        const showing = password.type === 'text';
        password.type = showing ? 'password' : 'text';
        toggle.innerHTML = showing
            ? '<i class="fa-regular fa-eye"></i>'
            : '<i class="fa-regular fa-eye-slash"></i>';
        toggle.setAttribute('aria-label', showing ? 'Mostrar contraseña' : 'Ocultar contraseña');
        password.focus();
    });

    form.addEventListener('submit', event => {
        let valid = true;
        alertBox.style.display = 'none';

        if (!email.value.trim() || !email.checkValidity()) {
            emailWrap.classList.add('invalid');
            document.getElementById('emailError').textContent = 'Ingresa un correo electrónico válido.';
            valid = false;
        }
        if (!password.value) {
            passwordWrap.classList.add('invalid');
            document.getElementById('passwordError').textContent = 'Ingresa tu contraseña.';
            valid = false;
        }
        if (!valid) {
            event.preventDefault();
            return;
        }

        if (remember.checked) {
            try { localStorage.setItem('bossify_login_email', email.value.trim()); } catch (_) {}
        } else {
            try { localStorage.removeItem('bossify_login_email'); } catch (_) {}
        }

        submit.disabled = true;
        submit.classList.add('loading');
        submit.querySelector('.button-text').textContent = 'Verificando acceso...';
    });
})();
