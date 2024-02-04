<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        $data = json_decode(
            file_get_contents(__DIR__."/content.json")
        );

        foreach($data as $row) {
            DB::table('ac_published_nodes')
                ->insert([
                    'id' => $row->id,
                    'type' => $row->type ?? 'string',
                    'name' => $row->name ?? null,
                    'is_routable' => $row->is_routable ?? false,
                    'parent_id' => $row->parent_id ?? null,
                ]);

            foreach($row->content ?? [] as $field => $entries) {
                foreach($entries as $entry) {
                    DB::table('ac_published_content')
                        ->insert([
                            'node_id' => $row->id,
                            'field' => $field,
                            'locale' => $entry->locale,
                            'content' => $entry->value,
                            'specificity' => $entry->specificity ?? 1,
                    ]);
                }
            }

            if(count($row->published ?? [])) {
                DB::table('ac_published_locales')
                    ->insert(array_map(fn($locale) => ['locale' => $locale, 'node_id' => $row->id],$row->published));
            }

        }
    }
}
