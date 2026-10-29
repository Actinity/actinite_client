<?php

namespace Tests\Feature;

use Actinity\ActiniteClient\ActiniteClient;
use Database\seeders\DatabaseSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ContentTransferTest extends TestCase
{
    private string $temporaryDirectory;

    private string $originalBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir().'/actinite-tests-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->temporaryDirectory.'/resources', 0755, true);
        $this->originalBasePath = $this->app->basePath();
        $this->app->setBasePath($this->temporaryDirectory);
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBasePath);
        File::deleteDirectory($this->temporaryDirectory);

        parent::tearDown();
    }

    public function test_dump_writes_the_expected_csv_columns_and_rows(): void
    {
        $this->artisan('act:dump')->assertSuccessful();

        foreach (['nodes', 'content', 'locales', 'relations'] as $table) {
            $file = fopen(resource_path("ac_content/{$table}.csv"), 'r');
            $headers = fgetcsv($file, escape: '');

            $this->assertSame($table === 'nodes', in_array('id', $headers));
            $rows = [];
            while (($row = fgetcsv($file, escape: '')) !== false) {
                $rows[] = array_combine($headers, $row);
            }
            fclose($file);

            $this->assertCount(DB::table('ac_published_'.$table)->count(), $rows);
            if ($table === 'nodes') {
                $this->assertSame('62', collect($rows)->firstWhere('_ref', 'conference.2026')['id']);
                $this->assertSame('', collect($rows)->firstWhere('id', '65')['_ref']);
            }
        }
    }

    public function test_dump_and_load_restore_content_relations_locales_and_clear_cached_reads(): void
    {
        $expected = $this->snapshot();
        $this->artisan('act:dump')->assertSuccessful();

        DB::table('ac_published_content')->where('node_id', 62)
            ->where('locale', 'en_GB')->where('field', 'title')->update(['content' => 'Stale title']);
        DB::table('ac_published_nodes')->insert([
            'id' => 999, '_definition' => 'speaker', '_name' => 'Stale node', '_ref' => 'speaker.stale',
        ]);
        DB::table('ac_published_locales')->insert(['node_id' => 999, 'locale' => 'en_GB']);
        $this->assertSame('Stale title', (new ActiniteClient('en_GB'))->byRef('conference.2026')->title);
        $this->assertNotNull((new ActiniteClient('en_GB'))->byRef('speaker.stale'));

        $this->artisan('act:load', ['--force' => true])->assertSuccessful();

        $this->assertSame($expected, $this->snapshot());
        $english = new ActiniteClient('en_GB');
        $french = new ActiniteClient('fr_FR');
        $this->assertSame('Conference 2026', $english->byRef('conference.2026')->title);
        $this->assertSame('Conférence 2026', $french->byId('10')->title);
        $this->assertSame(['Ada Lovelace', 'Grace Hopper', 'English-only speaker'], $english->byId('10')->speakers->pluck('name')->all());
        $this->assertSame(['Ada Lovelace', 'Grace Hopper'], $french->byId('10')->speakers->pluck('name')->all());
        $this->assertSame('Computing Society', $english->byId('10')->speakers->first()->organisation->first()->name);
        $this->assertNull($english->byRef('speaker.stale'));
    }

    public function test_dump_and_load_work_with_empty_tables(): void
    {
        // Foreign key cascades remove content, locale and relation rows too.
        DB::table('ac_published_nodes')->delete();
        $expected = $this->snapshot();

        $this->artisan('act:dump')->assertSuccessful();
        $this->seed(DatabaseSeeder::class);
        $this->artisan('act:load', ['--force' => true])->assertSuccessful();

        $this->assertSame($expected, $this->snapshot());
    }

    public function test_dump_and_load_preserve_rows_across_chunk_boundaries(): void
    {
        for ($i = 0; $i < 105; $i++) {
            $id = 1000 + $i;
            DB::table('ac_published_nodes')->insert([
                'id' => $id, '_definition' => 'speaker', '_name' => 'Speaker '.$i, '_ref' => null,
            ]);
            DB::table('ac_published_content')->insert([
                'node_id' => $id, 'locale' => 'en_GB', 'field' => 'name', 'content' => 'Speaker '.$i,
            ]);
            DB::table('ac_published_locales')->insert(['node_id' => $id, 'locale' => 'en_GB']);
            DB::table('ac_published_relations')->insert([
                'r_from' => 62, 'r_to' => $id, 'r_name' => 'speakers', 'r_order' => 100 + $i,
            ]);
        }
        $expected = $this->snapshot();

        $this->artisan('act:dump')->assertSuccessful();
        DB::table('ac_published_nodes')->delete();
        $this->artisan('act:load', ['--force' => true])->assertSuccessful();

        $this->assertSame($expected, $this->snapshot());
    }

    private function snapshot(): array
    {
        $tables = [];
        foreach (['nodes', 'content', 'locales', 'relations'] as $table) {
            $tables[$table] = DB::table('ac_published_'.$table)->get()
                ->map(fn ($row) => Arr::except((array) $row, $table === 'nodes' ? [] : ['id']))
                ->sortBy(fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))
                ->values()->all();
        }

        return $tables;
    }
}
