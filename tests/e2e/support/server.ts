import { type ChildProcess, execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

class TestServer {
    private static readonly CLOCK = '2027-01-10 10:00';

    private static readonly UPLOAD_LIMITS = ['-d', 'upload_max_filesize=12M', '-d', 'post_max_size=40M', '-d', 'memory_limit=256M'];

    private readonly root = fileURLToPath(new URL('../../../', import.meta.url));
    private readonly directory = mkdtempSync(join(realpathSync('/tmp'), 'rentclause-'));
    private readonly port: string;
    private process?: ChildProcess;

    constructor(port: string) {
        this.port = port;
    }

    run(): void {
        for (const signal of ['SIGINT', 'SIGTERM'] as const) {
            process.on(signal, () => this.stop(0));
        }

        try {
            writeFileSync(join(this.directory, 'rentclause.sqlite'), '');
            this.artisan('migrate:fresh', '--force');
            this.artisan('clock:fix', process.env.E2E_CLOCK ?? TestServer.CLOCK);
            this.artisan('db:seed', '--force', `--class=${process.env.E2E_SEEDER ?? 'Tests\\Support\\ScreenSeeder'}`);
            this.process = spawn('php', [...TestServer.UPLOAD_LIMITS, '-S', `127.0.0.1:${this.port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
                cwd: join(this.root, 'public'),
                env: this.env(),
                stdio: 'inherit',
            });
            this.process.on('exit', (code) => this.stop(code ?? 1));
        } catch (error) {
            console.error(error);
            this.stop(1);
        }
    }

    private artisan(...command: string[]): void {
        execFileSync('php', ['artisan', ...command], { cwd: this.root, env: this.env(), stdio: 'inherit' });
    }

    private env(): NodeJS.ProcessEnv {
        return {
            ...process.env,
            APP_ENV: 'testing',
            APP_URL: `http://127.0.0.1:${this.port}`,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: join(this.directory, 'rentclause.sqlite'),
            DOCUMENTS_PATH: join(this.directory, 'documents'),
            SESSION_DRIVER: 'database',
            CACHE_STORE: 'database',
            MAIL_MAILER: 'log',
        };
    }

    private stop(exitCode: number): void {
        this.process?.kill('SIGTERM');
        rmSync(this.directory, { recursive: true, force: true });
        process.exit(exitCode);
    }
}

new TestServer(process.argv[2]).run();
