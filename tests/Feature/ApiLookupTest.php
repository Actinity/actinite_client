<?php

namespace Tests\Feature;

use Actinity\ActiniteClient\ActiniteClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use LogicException;
use Mockery;
use Tests\TestCase;

class ApiLookupTest extends TestCase
{
    private string $title = 'Conference 2026';

    private array $cacheKeys = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['actinite.mode' => 'api', 'actinite.host' => 'https://cms.example.test', 'actinite.branch' => 'production']);
        Redis::shouldReceive('lpush')
            ->with('cms:cachekeys', Mockery::type('string'))
            ->andReturnUsing(function ($key, $value) {
                array_unshift($this->cacheKeys, $value);

                return count($this->cacheKeys);
            });
        Redis::shouldReceive('lpop')->with('cms:cachekeys')
            ->andReturnUsing(fn () => array_shift($this->cacheKeys));

        Http::preventStrayRequests();
        Http::fake(['https://cms.example.test/*' => fn () => Http::response(['nodes' => [
            ['id' => '10', '_definition' => 'conference', '_ref' => 'conference.2026', 'title' => $this->title, '_relations' => ['speakers' => ['11']]],
            ['id' => '11', '_definition' => 'speaker', '_ref' => 'speaker.ada', '_name' => 'Speaker internal name', 'name' => 'Ada Lovelace', '_relations' => []],
        ]])]);
    }

    public function test_api_mode_still_supports_direct_lookups_and_property_traversal(): void
    {
        $client = new ActiniteClient('en_GB');
        $conference = $client->byRef('conference.2026');

        $this->assertSame('Conference 2026', $conference->title);
        $this->assertSame('Ada Lovelace', $conference->speakers->first()->name);
        $this->assertSame('speaker.ada', $client->byId('11')->_ref);
        $this->assertNull($client->byId('zzzz'));
        $this->assertNull($client->byRef('missing'));
    }

    public function test_api_nodes_serialize_flat_content_and_preserve_system_fields(): void
    {
        $node = (new ActiniteClient('en_GB'))->byId('11');

        $this->assertSame('Speaker internal name', $node->_name);
        $this->assertSame('speaker', $node->_definition);
        $this->assertEquals([
            'id' => '11', '_definition' => 'speaker', '_ref' => 'speaker.ada',
            '_relations' => null,
            '_name' => 'Speaker internal name', 'name' => 'Ada Lovelace',
        ], json_decode(json_encode($node, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_api_node_json_includes_the_supplied_relation_ids_without_loading_targets(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['11'], $node->_relations->speakers);
        $this->assertSame(['11'], $json->_relations->speakers);
        Http::assertSentCount(1);
    }

    public function test_api_mode_cannot_silently_query_the_local_database(): void
    {
        $this->expectException(LogicException::class);
        (new ActiniteClient('en_GB'))->nodes();
    }

    public function test_clear_cache_invalidates_api_lookup_results(): void
    {
        $this->assertSame('Conference 2026', (new ActiniteClient('en_GB'))->byId('10')->title);
        $this->title = 'Updated conference';
        $this->assertSame('Conference 2026', (new ActiniteClient('en_GB'))->byId('10')->title);

        $this->artisan('act:clear-cache')->assertSuccessful();

        $this->assertSame('Updated conference', (new ActiniteClient('en_GB'))->byId('10')->title);
    }

    public function test_api_mode_cannot_silently_traverse_the_local_database(): void
    {
        $speaker = (new ActiniteClient('en_GB'))->byId('11');
        $this->expectException(LogicException::class);
        $speaker->incoming('speakers');
    }
}
