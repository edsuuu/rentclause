export class CopyButton {
    start() {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-copy]');
            if (button !== null) {
                this.copy(button);
            }
        });
    }

    async copy(button) {
        const field = document.getElementById(button.dataset.copy);
        try {
            await navigator.clipboard.writeText(field.value);
            this.announce(button, 'Código copiado');
        } catch {
            field.focus();
            field.select();
            this.announce(button, 'Selecionado: copie com o teclado');
        }
    }

    announce(button, message) {
        button.parentElement.querySelectorAll('[data-copy-message]').forEach((element) => {
            element.textContent = message;
        });
    }
}
