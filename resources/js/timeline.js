export class Timeline {
    start() {
        const observer = new MutationObserver((changes) => changes.forEach((change) => this.stampIfPaid(change)));
        document.querySelectorAll('[data-timeline]').forEach((timeline) => {
            observer.observe(timeline, { subtree: true, attributeFilter: ['data-state'], attributeOldValue: true });
        });
    }

    stampIfPaid({ target, oldValue }) {
        const isNewlyPaid = target.dataset.state === 'paid' && ['open', 'overdue'].includes(oldValue);
        if (!isNewlyPaid || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        target.querySelector('.stamp')?.animate(
            [
                { opacity: 0, scale: 2.6, rotate: '-24deg' },
                { opacity: 1, scale: 0.92, rotate: '-6deg', offset: 0.7 },
                { opacity: 1, scale: 1, rotate: '-8deg' },
            ],
            { duration: 420, easing: 'cubic-bezier(0.2, 0.8, 0.3, 1)' },
        );
        target.animate(
            [{ transform: 'rotate(0)' }, { transform: 'rotate(4deg)' }, { transform: 'rotate(-3deg)' }, { transform: 'rotate(0)' }],
            { duration: 700, delay: 260, easing: 'ease-out' },
        );
    }
}
