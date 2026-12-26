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
        const label = button.querySelector('[data-copy-label]');
        try {
            await navigator.clipboard.writeText(field.value);
            label.textContent = 'Código copiado';
        } catch {
            field.focus();
            field.select();
            label.textContent = 'Selecionado: copie com o teclado';
        }
    }
}
