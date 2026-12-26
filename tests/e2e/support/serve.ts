import { TestServer } from './server.ts';

const server = new TestServer(process.argv[2]);
for (const signal of ['SIGINT', 'SIGTERM'] as const) {
    process.on(signal, () => {
        server.stop();
        process.exit(0);
    });
}
server.start().on('exit', (code) => {
    server.stop();
    process.exit(code ?? 1);
});
