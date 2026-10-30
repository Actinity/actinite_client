<?php

namespace Actinity\ActiniteClient\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Load extends Command implements Isolatable
{
    protected $signature = 'act:load {--force}';
    protected $description = 'Load AC content from resources directory';

    public function handle()
    {
        if(!$this->option('force') && !$this->confirm('This will overwrite existing data, are you SURE?')) {
            exit;
        }

        $this->info('Loaded');

        foreach(['nodes','content','locales','relations'] as $table) {

            $file = fopen(resource_path("ac_content/{$table}.csv"),"r");

            $table = "ac_published_".$table;

            $headers = fgetcsv($file);

            DB::table($table)->delete();

            $i = 0;
            $rows = [];

            while($row = fgetcsv($file)) {
                if($i > 100) {
                    $this->commit($table,$rows);
                    $rows = [];
                    $i = 0;
                }
                $rows[] = array_combine($headers, array_map(fn($col) => $col === "" ? null : $col,$row));
                $i++;
            }

            $this->commit($table,$rows);

            fclose($file);
        }

        Artisan::call('act:clear-cache');
    }

    private function commit($table, $rows)
    {
        if(count($rows)) {
            DB::table($table)->insert($rows);
        }
    }
}