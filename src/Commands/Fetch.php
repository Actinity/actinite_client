<?php

namespace Actinity\ActiniteClient\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Fetch extends Command
{
    protected $signature = 'act:fetch {--force} {url}';
    protected $description = 'Fetch AC content from API';

    public function handle()
    {
        if(!$this->option('force') && !$this->confirm('This will overwrite existing data, are you SURE?')) {
            exit;
        }

        $context = stream_context_create([
            'http' => [
                'timeout'    => 30,
                'user_agent' => 'ActiniteClient/1.0',
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $url = rtrim($this->argument('url'),"/")."/";
        if(!str_starts_with($url, 'https://')) {
            $url = 'https://'.$url;
        }

        foreach(['nodes','content','locales','relations'] as $table) {

            $file = fopen($url.$table,"r",false,$context);

            $table = "ac_published_".$table;

            $headers = fgetcsv($file);
            $headers[0] = trim($headers[0],pack('CCC',0xef,0xbb,0xbf));

            if(str_starts_with($headers[0],"<")) {
                die("Does not look like CSV: ".substr($headers[0],0,100));
            }

            DB::table($table)->delete();

            $i = 0;
            $rows = [];

            while($row = fgetcsv($file)) {
                if($i > 500) {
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

        $this->info('Loaded');
    }

    private function commit($table, $rows)
    {
        if(count($rows)) {
            DB::table($table)->insert($rows);
        }
    }
}