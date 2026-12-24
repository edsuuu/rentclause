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
            button.textContent = 'Código copiado';
        } catch {
            field.focus();
            field.select();
            button.textContent = 'Selecionado: copie com o teclado';
        }
    }
}
