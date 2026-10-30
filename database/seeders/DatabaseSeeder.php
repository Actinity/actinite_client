<?php

namespace Database\seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/content.json'), false, 512, JSON_THROW_ON_ERROR);

        foreach ($data as $row) {
            DB::table('ac_published_nodes')
                ->insert([
                    'id' => $row->id,
                    '_definition' => $row->definition,
                    '_name' => $row->name,
                    '_ref' => $row->ref ?? null,
                ]);

            foreach ($row->content ?? [] as $field => $entries) {
                foreach ($entries as $entry) {
                    DB::table('ac_published_content')
                        ->insert([
                            'node_id' => $row->id,
                            'field' => $field,
                            'locale' => $entry->locale,
                            'content' => $entry->value,
                        ]);
                }
            }

            if (count($row->published ?? [])) {
                DB::table('ac_published_locales')
                    ->insert(array_map(fn ($locale) => ['locale' => $locale, 'node_id' => $row->id], $row->published));
            }
        }

        // Insert graph edges after all their source and target nodes exist.
        foreach ($data as $row) {
            foreach ($row->relations ?? [] as $relation) {
                DB::table('ac_published_relations')->insert([
                    'r_from' => $row->id,
                    'r_name' => $relation->name,
                    'r_to' => $relation->to,
                    'r_order' => $relation->order,
                ]);
            }
        }
    }
}
