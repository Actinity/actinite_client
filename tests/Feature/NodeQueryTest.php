<?php

namespace Tests\Feature;

use Actinity\ActiniteClient\ActiniteClient;
use Actinity\ActiniteClient\Node;
use Actinity\ActiniteClient\NodeQuery;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NodeQueryTest extends TestCase
{
    public function test_building_root_and_relationship_queries_is_lazy(): void
    {
        $client = new ActiniteClient('en_GB');
        $conference = $client->byRef('conference.2026');
        DB::enableQueryLog();
        DB::flushQueryLog();

        $query = $client->nodes()->whereDefinition('conference')
            ->whereHas('speakers.organisation', fn ($query) => $query->where('name', 'Computing Society'))
            ->with('speakers.organisation')->orderBy('title');
        $related = $conference->related('speakers')->whereIn('name', ['Ada Lovelace']);
        $incoming = $conference->incoming('speakers');

        $this->assertInstanceOf(NodeQuery::class, $query);
        $this->assertInstanceOf(NodeQuery::class, $incoming);
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame('Ada Lovelace', $related->first()->name);
        $this->assertNotEmpty(DB::getQueryLog());
    }

    public function test_root_queries_return_only_published_nodes_in_database_id_order(): void
    {
        $this->assertSame(['A', '10', '11', '12', '13', '14'], (new ActiniteClient('en_GB'))->nodes()->get()->pluck('id')->all());
        $this->assertSame(['A', '10', '11', '12', '13'], (new ActiniteClient('fr_FR'))->nodes()->get()->pluck('id')->all());
        $this->assertCount(0, (new ActiniteClient('de_DE'))->nodes()->get());
    }

    public function test_multiple_definitions_are_exact_matches_without_inheritance_or_duplicates(): void
    {
        config(['actinite.definitions.keynote.inherits' => ['speaker']]);
        DB::table('ac_published_nodes')->insert(['id' => 70, '_definition' => 'keynote', '_name' => 'Keynote', '_ref' => null]);
        DB::table('ac_published_locales')->insert(['node_id' => 70, 'locale' => 'en_GB']);

        $query = (new ActiniteClient('en_GB'))->nodes()->whereDefinition('speaker', 'organisation', 'speaker');

        $this->assertSame(['11', '12', '13', '14'], $query->get()->pluck('id')->all());
        $this->assertCount(0, (new ActiniteClient('en_GB'))->nodes()->whereDefinition('missing')->get());
    }

    public function test_field_predicates_combine_and_preserve_zero_values(): void
    {
        $client = new ActiniteClient('en_GB');

        $this->assertSame('speaker.ada', $client->nodes()->whereDefinition('speaker')
            ->where('name', 'like', 'Ada%')->whereIn('name', ['Ada Lovelace', 'Grace Hopper'])->first()->_ref);
        $this->assertSame(1, $client->nodes()->where('registration_count', '0')->count());
        $this->assertSame(1, $client->nodes()->whereIn('registration_count', [0])->count());
        $this->assertFalse($client->nodes()->whereIn('name', [])->exists());
        $this->assertFalse($client->nodes()->where('name', "Ada' OR 1=1 --")->exists());
    }

    public function test_field_filters_and_sorts_use_only_exact_locale_content(): void
    {
        DB::table('ac_published_content')->insert([
            'node_id' => 63, 'field' => 'biography', 'locale' => null, 'content' => 'Neutral text',
        ]);
        $client = new ActiniteClient('fr_FR');

        $this->assertFalse($client->nodes()->where('biography', 'Mathematician and writer.')->exists());
        $this->assertFalse($client->nodes()->where('biography', 'Neutral text')->exists());
        $this->assertSame(['11', '12'], $client->nodes()->whereDefinition('speaker')->orderBy('biography')->get()->pluck('id')->all());
    }

    public function test_text_sorting_has_stable_ties_and_missing_fields_last(): void
    {
        DB::table('ac_published_content')->insert([
            ['node_id' => 63, 'field' => 'rank', 'locale' => 'en_GB', 'content' => '2'],
            ['node_id' => 64, 'field' => 'rank', 'locale' => 'en_GB', 'content' => '10'],
            ['node_id' => 66, 'field' => 'rank', 'locale' => 'en_GB', 'content' => '2'],
        ]);
        $client = new ActiniteClient('en_GB');

        $this->assertSame(['12', '11', '14'], $client->nodes()->whereDefinition('speaker')->orderBy('rank')->get()->pluck('id')->all());
        $this->assertSame(['11', '14', '12'], $client->nodes()->whereDefinition('speaker')->orderBy('rank', 'desc')->get()->pluck('id')->all());
        $this->assertSame(['12'], $client->nodes()->whereDefinition('speaker')->where('rank', '<', '2')->get()->pluck('id')->all());
        $this->assertSame(['11', '12', '14'], $client->nodes()->whereDefinition('speaker')->orderBy('biography', 'desc')->get()->pluck('id')->all());
    }

    public function test_terminal_operations_do_not_mutate_the_query_and_clones_are_independent(): void
    {
        $query = (new ActiniteClient('en_GB'))->nodes()->whereDefinition('speaker');

        $this->assertSame('11', $query->first()->id);
        $this->assertSame(3, $query->count());
        $this->assertTrue($query->exists());
        $this->assertCount(3, $query->get());
        $this->assertSame(1, (clone $query)->where('name', 'Ada Lovelace')->count());
        $this->assertSame(['12', '14'], (clone $query)->offset(1)->limit(2)->get()->pluck('id')->all());
        $this->assertSame(2, (clone $query)->offset(1)->limit(2)->count());
        $this->assertNull((clone $query)->limit(0)->first());
        $this->assertSame(0, (clone $query)->limit(0)->count());
        $this->assertFalse((clone $query)->limit(0)->exists());
        $this->assertCount(3, $query->get());
        $this->assertNull((clone $query)->whereRef('missing')->first());
    }

    public function test_outgoing_queries_use_editorial_order_then_id_and_can_override_it(): void
    {
        DB::table('ac_published_relations')->where('r_from', 62)->where('r_to', 64)->update(['r_order' => 10]);
        $conference = (new ActiniteClient('en_GB'))->byRef('conference.2026');

        $this->assertSame(['11', '12', '14'], $conference->related('speakers')->get()->pluck('id')->all());
        $this->assertSame(['12', '14', '11'], $conference->related('speakers')->orderBy('name', 'desc')->get()->pluck('id')->all());
        $this->assertSame(3, $conference->related('speakers')->count());
        $this->assertTrue($conference->related('speakers')->exists());
    }

    public function test_incoming_queries_search_the_store_and_order_by_source_id(): void
    {
        $this->addIncomingEdges();
        $client = new ActiniteClient('fr_FR');
        $speaker = $client->byRef('speaker.ada');

        $this->assertSame(['A', '10', '13'], $speaker->incoming('speakers')->get()->pluck('id')->all());
        $this->assertSame(['A', '10'], $speaker->incoming('speakers')->whereDefinition('conference')->get()->pluck('id')->all());
        $this->assertSame(['10'], $speaker->incoming('speakers')->where('title', 'Conférence 2026')->get()->pluck('id')->all());
        $this->assertSame(['A', '10', '13', '14'], (new ActiniteClient('en_GB'))->byRef('speaker.ada')->incoming('speakers')->get()->pluck('id')->all());
    }

    public function test_both_relationship_directions_require_the_anchor_to_remain_published(): void
    {
        $speaker = (new ActiniteClient('fr_FR'))->byRef('speaker.ada');
        DB::table('ac_published_locales')->where('node_id', 63)->where('locale', 'fr_FR')->delete();

        $this->assertFalse($speaker->related('organisation')->exists());
        $this->assertFalse($speaker->incoming('speakers')->exists());
    }

    public function test_explicit_missing_or_unpublished_relationships_return_empty_results(): void
    {
        $client = new ActiniteClient('en_GB');
        $speaker = $client->byRef('speaker.english');
        $this->assertCount(0, $speaker->related('unknown')->get());
        $this->assertCount(0, $speaker->incoming('unknown')->get());

        DB::table('ac_published_locales')->where('node_id', 65)->delete();
        $ada = $client->byRef('speaker.ada');
        $this->assertCount(0, $ada->related('organisation')->get());
        $this->assertCount(0, $ada->organisation);
    }

    public function test_filtered_and_preloaded_relationships_remain_independent(): void
    {
        $conference = (new ActiniteClient('en_GB'))->nodes()->whereRef('conference.2026')->with('speakers')->first();

        $filtered = $conference->related('speakers')->where('name', 'Grace Hopper')->limit(1)->get();
        $this->assertSame(['12'], $filtered->pluck('id')->all());
        $this->assertSame(['11', '12', '14'], $conference->speakers->pluck('id')->all());
        $this->assertSame(['11', '12', '14'], $conference->related('speakers')->get()->pluck('id')->all());
    }

    public function test_graph_traversal_works_beyond_two_hops_and_through_cycles(): void
    {
        $conference = (new ActiniteClient('en_GB'))->byRef('conference.2026');
        $ada = $conference->speakers->first();
        $organisation = $ada->organisation->first();
        $grace = $organisation->members->last();

        $this->assertSame('Grace Hopper', $grace->name);
        $this->assertSame('Computing Society', $grace->organisation->first()->name);
        $this->assertSame('Ada Lovelace', $grace->organisation->first()->members->first()->name);
    }

    public function test_where_has_uses_existence_without_duplicate_roots(): void
    {
        $query = (new ActiniteClient('en_GB'))->nodes()->whereDefinition('conference')
            ->whereHas('speakers', fn ($query) => $query->whereIn('name', ['Ada Lovelace', 'Grace Hopper']));

        $this->assertSame(['10'], $query->get()->pluck('id')->all());
        $this->assertSame(1, $query->count());
        $this->assertTrue($query->exists());
    }

    public function test_nested_where_has_checks_publication_at_every_hop(): void
    {
        $client = new ActiniteClient('fr_FR');
        $this->assertFalse($client->nodes()->whereDefinition('conference')
            ->whereHas('speakers', fn ($query) => $query->where('name', 'Intervenant non publié'))->exists());
        $query = $client->nodes()->whereDefinition('conference')
            ->whereHas('speakers.organisation', fn ($query) => $query->where('name', 'Société informatique'));
        $this->assertSame(['10'], $query->get()->pluck('id')->all());

        DB::table('ac_published_locales')->where('node_id', 65)->where('locale', 'fr_FR')->delete();
        $this->assertFalse($query->exists());
    }

    public function test_where_doesnt_have_handles_missing_and_unpublished_targets(): void
    {
        $client = new ActiniteClient('fr_FR');
        $this->assertSame(['A'], $client->nodes()->whereDefinition('conference')->whereDoesntHave('speakers')->get()->pluck('id')->all());
        $this->assertSame(['A', '10'], $client->nodes()->whereDefinition('conference')
            ->whereDoesntHave('speakers', fn ($query) => $query->where('name', 'Intervenant non publié'))->get()->pluck('id')->all());
    }

    public function test_nested_traversal_does_not_jump_over_unpublished_intermediate_nodes(): void
    {
        DB::table('ac_published_locales')->whereIn('node_id', [63, 64])->where('locale', 'fr_FR')->delete();
        $client = new ActiniteClient('fr_FR');

        $this->assertNotNull($client->byId('13'));
        $this->assertFalse($client->nodes()->whereRef('conference.2026')->whereHas('speakers.organisation')->exists());
        $this->assertCount(0, $client->nodes()->whereRef('conference.2026')->with('speakers.organisation')->first()->speakers);
    }

    public function test_where_has_does_not_filter_eager_loaded_relationships(): void
    {
        $conference = (new ActiniteClient('en_GB'))->nodes()->whereDefinition('conference')
            ->whereHas('speakers', fn ($query) => $query->where('name', 'Ada Lovelace'))
            ->with('speakers.organisation')->first();

        $this->assertSame(['11', '12', '14'], $conference->speakers->pluck('id')->all());
        $this->assertSame('Computing Society', $conference->speakers->first()->organisation->first()->name);
    }

    public function test_eager_loading_prepares_nested_paths_without_further_reads(): void
    {
        $conference = (new ActiniteClient('fr_FR'))->nodes()->whereRef('conference.2026')
            ->with('speakers.organisation.members', 'speakers', 'unknown')->first();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(['11', '12'], $conference->speakers->pluck('id')->all());
        $this->assertSame('Société informatique', $conference->speakers->first()->organisation->first()->name);
        $this->assertSame('Grace Hopper', $conference->speakers->first()->organisation->first()->members->last()->name);
        $this->assertNull($conference->unknown);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_eager_loading_batches_relationships_for_multiple_roots(): void
    {
        $client = new ActiniteClient('en_GB');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $client->nodes()->whereRef('speaker.ada')->with('organisation')->get();
        $before = count(DB::getQueryLog());

        $this->addIncomingEdges();
        DB::table('ac_published_relations')->insert(['r_from' => 66, 'r_to' => 65, 'r_name' => 'organisation', 'r_order' => 0]);
        DB::flushQueryLog();
        $speakers = $client->nodes()->whereDefinition('speaker')->with('organisation')->get();

        $this->assertSame($before, count(DB::getQueryLog()));
        DB::flushQueryLog();
        $this->assertSame(['Computing Society', 'Computing Society', 'Computing Society'], $speakers->map(fn (Node $node) => $node->organisation->first()->name)->all());
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_fields_and_relationships_with_colliding_names_have_explicit_accessors(): void
    {
        DB::table('ac_published_content')->insert([
            ['node_id' => 62, 'field' => 'definition', 'locale' => 'en_GB', 'content' => 'Conference category'],
            ['node_id' => 62, 'field' => 'ref', 'locale' => 'en_GB', 'content' => 'Visible reference'],
            ['node_id' => 62, 'field' => 'speakers', 'locale' => 'en_GB', 'content' => 'Speaker heading'],
            ['node_id' => 62, 'field' => '123_name', 'locale' => 'en_GB', 'content' => 'Numeric prefix'],
        ]);
        DB::table('ac_published_relations')->insert(['r_from' => 62, 'r_to' => 63, 'r_name' => 'related', 'r_order' => 0]);
        $conference = (new ActiniteClient('en_GB'))->byRef('conference.2026');

        $this->assertSame('10', $conference->id);
        $this->assertSame('conference', $conference->_definition);
        $this->assertSame('conference.2026', $conference->_ref);
        $this->assertSame('Conference category', $conference->definition);
        $this->assertSame('Visible reference', $conference->ref);
        $this->assertSame('Speaker heading', $conference->speakers);
        $this->assertSame('Numeric prefix', $conference->field('123_name'));
        $this->assertCount(3, $conference->related('speakers')->get());
        $this->assertSame('Ada Lovelace', $conference->related('related')->first()->name);
    }

    public function test_node_json_has_content_and_system_fields_in_one_flat_object(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.ada');
        $json = json_encode($node, JSON_THROW_ON_ERROR);
        $expected = [
            'id' => '11', '_definition' => 'speaker', '_ref' => 'speaker.ada',
            '_relations' => ['organisation' => ['13']],
            'name' => 'Ada Lovelace', 'biography' => 'Mathematician and writer.',
        ];

        $this->assertJsonStringEqualsJsonString(json_encode($expected, JSON_THROW_ON_ERROR), $json);
        $this->assertArrayNotHasKey('fields', json_decode($json, true, flags: JSON_THROW_ON_ERROR));
        $this->assertInstanceOf(\stdClass::class, json_decode($json, flags: JSON_THROW_ON_ERROR));
    }

    public function test_numeric_field_slugs_keep_their_names_in_flat_json(): void
    {
        DB::table('ac_published_content')->insert([
            ['node_id' => 63, 'field' => '123', 'locale' => 'en_GB', 'content' => 'Numeric field'],
            ['node_id' => 63, 'field' => '0', 'locale' => 'en_GB', 'content' => 'Zero field'],
        ]);
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.ada');
        $json = json_decode(json_encode($node, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Numeric field', $node->{'123'});
        $this->assertSame('Zero field', $node->field('0'));
        $this->assertSame('Numeric field', $json['123']);
        $this->assertSame('Zero field', $json['0']);
    }

    #[DataProvider('reservedFieldNames')]
    public function test_reserved_field_names_are_rejected_when_content_is_hydrated(string $name): void
    {
        DB::table('ac_published_content')->insert([
            'node_id' => 63, 'field' => $name, 'locale' => 'en_GB', 'content' => 'Invalid field',
        ]);

        $this->expectException(InvalidArgumentException::class);
        (new ActiniteClient('en_GB'))->byRef('speaker.ada');
    }

    #[DataProvider('reservedFieldNames')]
    public function test_reserved_field_names_are_rejected_by_explicit_field_access(string $name): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.ada');
        $this->expectException(InvalidArgumentException::class);
        $node->field($name);
    }

    public static function reservedFieldNames(): array
    {
        return [['id'], ['_definition'], ['_ref'], ['_relations'], ['_private'], ['_']];
    }

    public function test_preloading_preserves_serialization_and_handles_finite_paths_through_cycles(): void
    {
        $client = new ActiniteClient('en_GB');
        $plain = $client->byRef('conference.2026');
        $preloaded = $client->nodes()->whereRef('conference.2026')->with('speakers.organisation.members.organisation')->first();

        $this->assertSame(json_encode($plain, JSON_THROW_ON_ERROR), json_encode($preloaded, JSON_THROW_ON_ERROR));
        $this->assertSame('Computing Society', $preloaded->speakers->first()->organisation->first()->members->last()->organisation->first()->name);
    }

    public function test_numeric_relationship_slugs_are_supported_explicitly(): void
    {
        DB::table('ac_published_relations')->insert(['r_from' => 62, 'r_to' => 63, 'r_name' => '123', 'r_order' => 0]);
        $conference = (new ActiniteClient('en_GB'))->nodes()->whereRef('conference.2026')->with('123')->first();

        $this->assertSame('Ada Lovelace', $conference->related('123')->first()->name);
        $this->assertSame('Ada Lovelace', $conference->{'123'}->first()->name);
    }

    public function test_nodes_expose_metadata_and_fields_through_array_access(): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.ada');

        $this->assertSame('11', $node['id']);
        $this->assertSame('speaker', $node['_definition']);
        $this->assertSame('speaker.ada', $node['_ref']);
        $this->assertSame('Ada Lovelace', $node['name']);
        $this->assertTrue(isset($node['name']));
        $this->assertFalse(isset($node['missing']));
        $this->assertNull($node['missing']);
        $this->assertNull($node->field('missing'));
    }

    #[DataProvider('nodeMutations')]
    public function test_nodes_are_read_only(string $operation): void
    {
        $node = (new ActiniteClient('en_GB'))->byRef('speaker.ada');
        $this->expectException(\LogicException::class);
        switch ($operation) {
            case 'array set': $node['name'] = 'Changed';
                break;
            case 'array unset': unset($node['name']);
                break;
            case 'property set': $node->name = 'Changed';
                break;
            case 'property unset': unset($node->name);
                break;
        }
    }

    public static function nodeMutations(): array
    {
        return array_map(fn ($operation) => [$operation], ['array set', 'array unset', 'property set', 'property unset']);
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_query_arguments_are_rejected(string $method, array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ActiniteClient('en_GB'))->nodes()->{$method}(...$arguments);
    }

    public static function invalidQueries(): array
    {
        return [
            'no definition' => ['whereDefinition', []],
            'definition punctuation' => ['whereDefinition', ['speaker-name']],
            'non-ASCII definition' => ['whereDefinition', ['conférence']],
            'field punctuation' => ['where', ['speaker.name', 'Ada']],
            'empty field' => ['where', ['', 'Ada']],
            'reserved ID field' => ['where', ['id', '11']],
            'reserved ID field in set' => ['whereIn', ['id', ['11']]],
            'reserved ID sort field' => ['orderBy', ['id']],
            'system field in predicate' => ['where', ['_definition', 'speaker']],
            'underscore prefix in set' => ['whereIn', ['_private', ['value']]],
            'system sort field' => ['orderBy', ['_ref']],
            'non-scalar value' => ['where', ['name', ['Ada']]],
            'invalid operator' => ['where', ['name', 'is not null; --', 'Ada']],
            'invalid sort field' => ['orderBy', ['name; drop table nodes']],
            'invalid sort direction' => ['orderBy', ['name', 'sideways']],
            'empty path segment' => ['with', ['speakers..organisation']],
            'invalid relationship path' => ['whereHas', ['speakers.bad-name']],
            'invalid public ID' => ['whereId', ['bad-id']],
            'negative limit' => ['limit', [-1]],
            'negative offset' => ['offset', [-1]],
        ];
    }

    private function addIncomingEdges(): void
    {
        DB::table('ac_published_relations')->insert([
            ['r_from' => 10, 'r_to' => 63, 'r_name' => 'speakers', 'r_order' => 900],
            ['r_from' => 65, 'r_to' => 63, 'r_name' => 'speakers', 'r_order' => 0],
            ['r_from' => 66, 'r_to' => 63, 'r_name' => 'speakers', 'r_order' => 0],
            ['r_from' => 67, 'r_to' => 63, 'r_name' => 'speakers', 'r_order' => 0],
        ]);
    }
}
