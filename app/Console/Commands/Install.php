<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Engine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use PDO;
use Symfony\Component\Process\Process;
use Throwable;

class Install extends Command
{
    protected $signature = 'amarchobi:install {--email=} {--password=}';

    protected $description = 'Create the database, the tables and the admin login, then check the server';

    public function handle(): int
    {
        $c = config('database.connections.mysql');
        try {
            $pdo = new PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password']);
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.str_replace('`', '', $c['database']).'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (Throwable $e) {
            $this->error('MySQL did not answer. Start MySQL in the XAMPP control panel and check DB_ lines in .env');
            $this->line($e->getMessage());

            return self::FAILURE;
        }
        Artisan::call('migrate', ['--force' => true], $this->output);

        if ($this->option('email') || ! User::exists()) {
            $email = $this->option('email') ?: $this->ask('Admin email');
            $password = $this->option('password') ?: $this->secret('Admin password, at least 10 characters');
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 10) {
                $this->error('Use a real email address and a password of at least 10 characters, then run this again.');

                return self::FAILURE;
            }
            User::updateOrCreate(['email' => $email], ['name' => 'Admin', 'password' => $password]);
            $this->info("Admin login saved for $email");
        }

        return $this->check();
    }

    private function check(): int
    {
        $p = new Process([Engine::python(), base_path('engine/cleaner.py'), '--check']);
        $p->setTimeout(120)->run();
        $engine = json_decode(trim($p->getOutput()), true);
        $rows = [
            ['Photo engine', $engine ? "ready, model {$engine['model']}" : 'NOT READY: run setup.bat again', (bool) $engine],
            ['ZIP support', extension_loaded('zip') ? 'on' : 'OFF: remove the ; before extension=zip in php.ini', extension_loaded('zip')],
            ['curl', extension_loaded('curl') ? 'on' : 'OFF: remove the ; before extension=curl in php.ini', extension_loaded('curl')],
            ['Upload limits', (config('amarchobi.photo_limit') ?: 'any number of').' photos, '.(config('amarchobi.file_limit_mb') ? config('amarchobi.file_limit_mb').' MB' : 'any size').' each', true],
            ['Free disk space', round(disk_free_space(storage_path()) / 1073741824).' GB', true],
            ['Google Drive key', config('amarchobi.google_key') ? 'set' : 'not set, folders use the public list', true],
        ];
        $this->newLine();
        foreach ($rows as [$name, $state]) {
            $this->components->twoColumnDetail($name, $state);
        }
        if (! $engine) {
            $this->line($p->getErrorOutput());
        }

        return collect($rows)->every(fn ($r) => $r[2]) ? self::SUCCESS : self::FAILURE;
    }
}
