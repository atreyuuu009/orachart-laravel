<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

class ImportSchema extends Command
{
    protected $signature = 'db:import-schema {--file=database/schema/orachart_schema_v1.sql}';

    protected $description = 'Import a SQL file using the configured database connection';

    public function handle(): int
    {
        $path = base_path($this->option('file'));

        if (! is_file($path)) {
            $this->error("SQL file not found: {$path}");

            return self::FAILURE;
        }

        // The schema file contains multiple statements, so enable them for this import.
        config(['database.connections.mysql.options' => [
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
        ]]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        DB::unprepared(file_get_contents($path));

        $this->info('Imported '.$this->option('file'));

        return self::SUCCESS;
    }
}
