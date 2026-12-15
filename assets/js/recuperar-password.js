document.addEventListener('DOMContentLoaded', () => {

    const recoveryForm = document.getElementById('recoveryForm');
    const codeForm = document.getElementById('codeForm');
    const newPasswordForm = document.getElementById('newPasswordForm');

    function controlarEnvio(form, buttonId, texto) {
        if (!form) return;

        form.addEventListener('submit', (event) => {

            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
                return;
            }

            const button = document.getElementById(buttonId);

            if (button) {
                button.disabled = true;
                button.innerHTML = `
                    <span>${texto}</span>
                    <i class="fa-solid fa-circle-notch fa-spin"></i>
                `;
            }
        });
    }

    controlarEnvio(
        recoveryForm,
        'recoveryButton',
        'Enviando código...'
    );

    controlarEnvio(
        codeForm,
        'codeButton',
        'Verificando...'
    );

    controlarEnvio(
        newPasswordForm,
        'newPasswordButton',
        'Guardando contraseña...'
    );

    const codigo = document.getElementById('codigo');

    if (codigo) {
        codigo.addEventListener('input', () => {
            codigo.value = codigo.value.replace(/\D/g, '').slice(0, 6);
        });
    }

    document.querySelectorAll('.password-toggle').forEach(button => {

        button.addEventListener('click', () => {

            const input = document.getElementById(button.dataset.target);

            if (!input) return;

            const mostrar = input.type === 'password';

            input.type = mostrar ? 'text' : 'password';

            button.innerHTML = mostrar
                ? '<i class="fa-regular fa-eye-slash"></i>'
                : '<i class="fa-regular fa-eye"></i>';
        });

    });

    if (newPasswordForm) {

        newPasswordForm.addEventListener('submit', (event) => {

            const password = document.getElementById('password');
            const confirmar = document.getElementById('confirmar_password');

            if (password.value !== confirmar.value) {
                event.preventDefault();
                alert('Las contraseñas no coinciden.');
                confirmar.focus();

                const button = document.getElementById('newPasswordButton');

                if (button) {
                    button.disabled = false;
                    button.innerHTML = `
                        <span>Guardar nueva contraseña</span>
                        <i class="fa-solid fa-check"></i>
                    `;
                }
            }

        });

    }

});