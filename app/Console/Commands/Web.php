<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes a small Apache configuration for this app alone. XAMPP's own site and its files are not
 * touched. PHP's test server (artisan serve) answers one request at a time on Windows, so a long
 * download used to block the whole site. Apache answers many at once.
 */
class Web extends Command
{
    protected $signature = 'amarchobi:web {--port=8000} {--root= : Apache folder} {--modules= : Apache modules folder} {--php-module= : PHP module for Apache} {--user=}';

    protected $description = 'Write the Apache configuration used by start.bat';

    public function handle(): int
    {
        $php = str_replace('\\', '/', dirname(PHP_BINARY));
        $root = str_replace('\\', '/', $this->option('root') ?: dirname($php).'/apache');
        $modules = $this->option('modules') ?: "$root/modules";
        $phpModule = $this->option('php-module') ?: "$php/php8apache2_4.dll";
        $public = str_replace('\\', '/', public_path());
        $logs = str_replace('\\', '/', storage_path('logs'));
        $port = (int) $this->option('port');
        if (! is_dir($modules) || ! is_file($phpModule)) {
            $this->error("Apache was not found in $root");

            return self::FAILURE;
        }
        $load = collect(['authz_core', 'dir', 'mime', 'rewrite', 'setenvif', 'log_config', 'mpm_prefork'])
            ->filter(fn ($m) => is_file("$modules/mod_$m.so") && ($m !== 'mpm_prefork' || PHP_OS_FAMILY !== 'Windows'))
            ->map(fn ($m) => "LoadModule {$m}_module \"$modules/mod_$m.so\"")->implode("\n");
        $dlls = collect(['php8ts.dll', 'libpq.dll', 'libsqlite3.dll'])->filter(fn ($f) => is_file("$php/$f"))
            ->map(fn ($f) => "LoadFile \"$php/$f\"")->implode("\n");
        $ini = is_file("$php/php.ini") ? "PHPINIDir \"$php\"" : '';
        $types = is_file("$root/conf/mime.types") ? "$root/conf/mime.types" : '/etc/mime.types';
        $user = $this->option('user') ? "User {$this->option('user')}\nGroup {$this->option('user')}" : '';

        $conf = <<<CONF
# Written by start.bat each time. Changes here are lost
ServerRoot "$root"
ServerName localhost
Listen $port
$dlls
$load
LoadModule php_module "$phpModule"
$ini
$user
PidFile "$logs/web.pid"
ErrorLog "$logs/web.log"
LogLevel warn
TypesConfig "$types"
AddType font/woff2 .woff2
AddType text/javascript .js

DocumentRoot "$public"
DirectoryIndex index.php
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory "$public">
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>

# Large files over slow Wi-Fi
Timeout 600
LimitRequestBody 0
EnableSendfile Off
EnableMMAP Off
<IfModule mpm_winnt_module>
    ThreadsPerChild 64
    ThreadStackSize 8388608
    AcceptFilter http none
    AcceptFilter https none
</IfModule>

php_admin_value upload_max_filesize 32M
php_admin_value post_max_size 40M
php_admin_value memory_limit 512M
php_admin_value max_execution_time 0
php_admin_value max_input_time -1
php_admin_flag output_buffering Off
php_admin_flag zlib.output_compression Off

CONF;
        File::put(storage_path('app/web.conf'), $conf);
        $this->info('Apache configuration written');

        return self::SUCCESS;
    }
}
