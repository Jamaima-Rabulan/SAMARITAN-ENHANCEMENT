<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'database:backup';

    protected $description = 'Write a private nightly MySQL backup using mysqldump';

    public function handle(): int
    {
        $c = config('database.connections.mysql');
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $options = tempnam($dir, 'mysql-');
        chmod($options, 0600);
        $escape = fn ($v) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $v).'"';
        $target = $dir.'/samaritan-'.now()->format('Y-m-d-His').'-'.bin2hex(random_bytes(3)).'.sql';
        $partial = $target.'.partial';
        $handle = null;
        try {
            file_put_contents($options, "[client]\nuser=".$escape($c['username'])."\npassword=".$escape($c['password'])."\nhost=".$escape($c['host'])."\nport=".(int) $c['port']."\n");
            $handle = fopen($partial, 'xb');
            chmod($partial, 0600);
            $p = new Process([config('app.mysqldump_binary', 'mysqldump'), '--defaults-extra-file='.$options, '--single-transaction', '--routines', '--triggers', '--no-tablespaces', $c['database']]);
            $p->setTimeout(3600);
            $p->run(function ($type, $bytes) use ($handle) {
                if ($type === Process::OUT) {
                    fwrite($handle, $bytes);
                }
            });
            fclose($handle);
            $handle = null;
            if (! $p->isSuccessful()) {
                @unlink($partial);
                $this->error('Backup failed. Check the mysqldump path and database permissions.');

                return self::FAILURE;
            }
            rename($partial, $target);
            $this->info('Private database backup created: '.basename($target));

            return self::SUCCESS;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }@unlink($options);
        }
    }
}
