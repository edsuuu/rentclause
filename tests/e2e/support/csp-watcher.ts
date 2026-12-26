import type { BrowserContext } from '@playwright/test';

export class CspWatcher {
    private readonly found: string[] = [];

    constructor(private readonly expectedStatus?: number) {}

    async watch(context: BrowserContext): Promise<void> {
        await context.exposeBinding('reportCspViolation', (_source, violation: string) => {
            this.found.push(violation);
        });
        await context.addInitScript(() => {
            document.addEventListener('securitypolicyviolation', (event) => {
                const report = (window as unknown as { reportCspViolation: (violation: string) => void }).reportCspViolation;
                report(`${event.effectiveDirective} bloqueou ${event.blockedURI} em ${event.documentURI}`);
            });
        });
        context.on('console', (message) => {
            const isExpectedStatus = this.expectedStatus !== undefined && message.text().includes(`status of ${this.expectedStatus}`);
            if (isExpectedStatus) {
                return;
            }
            if (message.type() === 'error' || /Content[ -]Security[ -]Policy|\bCSP\b/.test(message.text())) {
                this.found.push(`console: ${message.text()}`);
            }
        });
        context.on('weberror', (error) => {
            this.found.push(`erro na página: ${error.error().message}`);
        });
    }

    violations(): string[] {
        return [...this.found];
    }
}
