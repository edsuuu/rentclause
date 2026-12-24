<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Larga vários processos PHP no mesmo instante contra o mesmo banco: SQLite em arquivo ou o banco
 * que as variáveis DB_* apontarem.
 */
final class Race
{
    private static ?string $databasePath = null;

    public static function prepare(): void
    {
        if (config('database.default') === 'sqlite') {
            self::$databasePath = storage_path('framework/testing/race-'.getmypid().'.sqlite');
            touch(self::$databasePath);
            config(['database.connections.sqlite.database' => self::$databasePath]);
            DB::purge();
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        config(['filesystems.disks.local.root' => self::documentsPath()]);
    }

    public static function cleanUp(): void
    {
        DB::disconnect();
        File::deleteDirectory(self::documentsPath());
        if (is_null(self::$databasePath)) {
            return;
        }

        foreach (['', '-wal', '-shm'] as $suffix) {
            if (file_exists(self::$databasePath.$suffix)) {
                unlink(self::$databasePath.$suffix);
            }
        }
        self::$databasePath = null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, int> quantos processos deram cada resultado
     */
    public static function run(int $processes, string $scenario, array $arguments): array
    {
        $environment = [...getenv(), 'APP_ENV' => 'testing', 'DB_BUSY_TIMEOUT' => '60000', 'DOCUMENTS_PATH' => self::documentsPath()];
        if (! is_null(self::$databasePath)) {
            $environment['DB_DATABASE'] = self::$databasePath;
        }

        $workers = [];
        foreach (range(1, $processes) as $number) {
            $command = [PHP_BINARY, base_path('tests/Race/worker.php'), $scenario, json_encode($arguments, JSON_THROW_ON_ERROR), (string) $number];
            $pipes = [];
            $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, base_path(), $environment);
            if ($process === false) {
                throw new RuntimeException('Não foi possível abrir o processo da corrida.');
            }
            $workers[] = [$process, $pipes];
        }

        foreach ($workers as [, $pipes]) {
            $line = fgets($pipes[1]);
            if ($line !== "pronto\n") {
                throw new RuntimeException('Processo da corrida não subiu: '.$line.stream_get_contents($pipes[1]));
            }
        }

        foreach ($workers as [, $pipes]) {
            fwrite($pipes[0], "\n");
        }

        $results = [];
        foreach ($workers as [$process, $pipes]) {
            $results[] = mb_trim((string) stream_get_contents($pipes[1]));
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($process);
        }

        return array_count_values($results);
    }

    private static function documentsPath(): string
    {
        return storage_path('framework/testing/race-documents-'.getmypid());
    }
}
