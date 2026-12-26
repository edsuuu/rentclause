import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export class Mailbox {
    private static readonly FILE = fileURLToPath(new URL('../../../storage/logs/mail.log', import.meta.url));

    static lastInvitation(email: string): string {
        const lastMessage = readFileSync(Mailbox.FILE, 'utf8').split(/^To: /m).filter((message) => message.startsWith(email)).at(-1);
        const path = lastMessage?.match(/\/convite\/\w{64}/)?.[0];
        if (path === undefined) {
            throw new Error(`Nenhum convite para ${email} no arquivo de e-mails.`);
        }

        return path;
    }

    static subjectsTo(email: string): string[] {
        // Aviso sai com o nome da pessoa antes do e-mail; convite, só com o e-mail.
        const messages = readFileSync(Mailbox.FILE, 'utf8').split(/^To: /m).filter((message) => message.split('\n', 1)[0].includes(email));

        return messages.map((message) => message.match(/^Subject: (.*)$/m)?.[1] ?? '');
    }
}
