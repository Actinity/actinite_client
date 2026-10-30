<?php

namespace Actinity\ActiniteClient\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Dump extends Command
{
    protected $signature = 'act:dump';
    protected $description = 'Dump AC content to resources directory';

    public function handle()
    {
        if(!file_exists(resource_path('ac_content'))) {
            mkdir(resource_path('ac_content'));
            $this->info('Created ac_content directory in resources');
        }

        foreach(['nodes','content','locales','relations'] as $table) {

            $file = fopen(resource_path("ac_content/{$table}.csv"),"w");

            $keepIds = $table === 'nodes';
            $table = "ac_published_".$table;

            $headers = Schema::getColumnListing($table);
            if(!$keepIds) {
                $headers = array_diff($headers,['id']);
            }

            fputcsv($file, $headers);

            DB::table($table)->chunkById(100,function($rows) use($file, $headers) {
                foreach($rows as $row) {
                    fputcsv($file, array_intersect_key((array) $row, array_flip($headers)));
                }
            });
            fclose($file);
        }
    }
}