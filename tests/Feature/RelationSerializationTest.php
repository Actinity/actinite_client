<?php

namespace Tests\Feature;

use Actinity\ActiniteClient\ActiniteClient;
use Illuminate\Support\Facades\DB;
use stdClass;
use Tests\TestCase;

class RelationSerializationTest extends TestCase
{
    public function test_relation_ids_use_editorial_order_and_filter_publication_by_locale(): void
    {
        $english = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        $french = (new ActiniteClient('fr_FR'))->byRef('conference.2026');

        $this->assertInstanceOf(stdClass::class, $english->_relations);
        $this->assertSame(['11', '12', '14'], $english->_relations->speakers);
        $this->assertSame(['11', '12'], $french->_relations->speakers);
        $this->assertSame(['11', '12'], $french['_relations']->speakers);
        $this->assertTrue(isset($french->_relations));
        $this->assertSame(['11', '12'], json_decode(json_encode($french, JSON_THROW_ON_ERROR))->_relations->speakers);
    }

    public function test_no_outgoing_relationships_serialize_as_null(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.english');
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNull($node->_relations);
        $this->assertNull($node['_relations']);
        $this->assertFalse(isset($node->_relations));
        $this->assertArrayHasKey('_relations', $json);
        $this->assertNull($json['_relations']);
    }

    public function test_relationships_with_no_published_targets_have_empty_arrays(): void
    {
        DB::table('ac_published_locales')->where('node_id', 65)->where('locale', 'fr_FR')->delete();
        $node = (new ActiniteClient('fr_FR'))->byRef('speaker.ada');
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        $this->assertInstanceOf(stdClass::class, $json->_relations);
        $this->assertSame([], $json->_relations->organisation);
        $this->assertCount(0, $node->organisation);
    }

    public function test_serialization_needs_no_further_queries_and_does_not_embed_nodes(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        DB::enableQueryLog();
        DB::flushQueryLog();

        $data = $node->jsonSerialize();
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['11', '12', '14'], $data['_relations']->speakers);
        $this->assertSame(['11', '12', '14'], $json->_relations->speakers);
        $this->assertObjectNotHasProperty('speakers', $json);
        $this->assertObjectNotHasProperty('fields', $json);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_filters_and_preloading_do_not_change_the_serialized_id_map(): void
    {
        $client = new ActiniteClient('en_GB');
        $node = $client->byRef('conference.2026');
        $before = json_encode($node, JSON_THROW_ON_ERROR);
        $node->related('speakers')->where('name', 'Grace Hopper')->orderBy('name', 'desc')->get();
        $node->incoming('members')->get();
        $this->assertSame($before, json_encode($node, JSON_THROW_ON_ERROR));

        $preloaded = $client->nodes()->whereRef('conference.2026')->with('speakers.organisation.members')->first();
        $this->assertSame($before, json_encode($preloaded, JSON_THROW_ON_ERROR));
    }

    public function test_numeric_relationship_names_are_json_object_keys_and_ids_are_json_arrays(): void
    {
        DB::table('ac_published_relations')->where('r_from', 62)->delete();
        DB::table('ac_published_relations')->insert([
            ['r_from' => 62, 'r_to' => 64, 'r_name' => '0', 'r_order' => 20],
            ['r_from' => 62, 'r_to' => 63, 'r_name' => '0', 'r_order' => 10],
            ['r_from' => 62, 'r_to' => 65, 'r_name' => '1', 'r_order' => 0],
        ]);
        $node = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        $this->assertInstanceOf(stdClass::class, $json->_relations);
        $this->assertSame(['11', '12'], $json->_relations->{'0'});
        $this->assertSame(['13'], $json->_relations->{'1'});
    }

    public function test_order_ties_are_resolved_by_target_id(): void
    {
        DB::table('ac_published_relations')->where('r_from', 62)->update(['r_order' => 0]);
        $node = (new ActiniteClient('en_GB'))->byRef('conference.2026');

        $this->assertSame(['11', '12', '14'], $node->_relations->speakers);
        $this->assertSame($node->_relations->speakers, $node->speakers->pluck('id')->all());
    }

    public function test_modifying_the_exposed_map_does_not_change_the_node_snapshot(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        $map = $node->_relations;
        $map->speakers[] = 'zzzz';
        $map->other = [];

        $this->assertSame(['11', '12', '14'], $node->_relations->speakers);
        $this->assertObjectNotHasProperty('other', $node->_relations);
    }
}
