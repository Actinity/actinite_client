<?php

namespace Tests\Feature;

use Actinity\ActiniteClient\ActiniteClient;
use Actinity\ActiniteClient\Node;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActiniteClientTest extends TestCase
{
    public function test_a_node_can_be_looked_up_by_its_base_62_id(): void
    {
        // Database ID 62 is public ID "10", not decimal ID 10.
        $conference = (new ActiniteClient('en_GB'))->byId('10');

        $this->assertInstanceOf(Node::class, $conference);
        $this->assertSame('10', $conference->id);
        $this->assertSame('conference', $conference->_definition);
        $this->assertSame('conference.2026', $conference->_ref);
        $this->assertSame('Conference 2026', $conference->title);
        $this->assertSame('0', $conference->registration_count);
    }

    public function test_a_node_can_be_looked_up_by_reference(): void
    {
        $client = new ActiniteClient('en_GB');
        $conference = $client->byRef('conference.2026');

        $this->assertInstanceOf(Node::class, $conference);
        $this->assertSame('Conference 2026', $conference->title);
        $this->assertEquals($conference->jsonSerialize(), $client->byId($conference->id)->jsonSerialize());
        $this->assertEquals($conference->jsonSerialize(), $client->byRef('conference.2026')->jsonSerialize());
    }

    public function test_unknown_ids_and_references_return_null(): void
    {
        $client = new ActiniteClient('en_GB');

        $this->assertNull($client->byId('zzzz'));
        $this->assertNull($client->byId('zzzz'));
        $this->assertNull($client->byRef('conference.missing'));
        $this->assertSame('Conference 2026', $client->byRef('conference.2026')->title);
    }

    public function test_relations_return_nodes_in_their_explicit_order(): void
    {
        $conference = (new ActiniteClient('en_GB'))->byRef('conference.2026');

        $this->assertSame([
            'Ada Lovelace', 'Grace Hopper', 'English-only speaker',
        ], $conference->speakers->map(fn (Node $speaker) => $speaker->name)->all());
        $this->assertSame([0, 1, 2], $conference->speakers->keys()->all());
        $this->assertSame('speaker', $conference->speakers->first()->_definition);
        $this->assertSame('Computing Society', $conference->speakers->first()->organisation->first()->name);
    }

    public function test_related_nodes_can_also_be_looked_up_directly(): void
    {
        $client = new ActiniteClient('en_GB');
        $speaker = $client->byRef('conference.2026')->speakers->first();

        $this->assertEquals($speaker->jsonSerialize(), $client->byId($speaker->id)->jsonSerialize());
        $this->assertEquals($speaker->jsonSerialize(), $client->byRef('speaker.ada')->jsonSerialize());
    }

    public function test_missing_fields_and_relations_return_null(): void
    {
        $speaker = (new ActiniteClient('en_GB'))->byRef('speaker.ada');

        $this->assertNull($speaker->unknown_field);
        $this->assertNull($speaker->unknown_relation);
    }

    public function test_clients_read_exact_locale_content_independently(): void
    {
        $english = new ActiniteClient('en_GB');
        $french = new ActiniteClient('fr_FR');

        $this->assertSame('Conference 2026', $english->byRef('conference.2026')->title);
        $this->assertSame('Conférence 2026', $french->byRef('conference.2026')->title);
        $this->assertSame('Conference 2026', (new ActiniteClient('en_GB'))->byId('10')->title);
        $this->assertSame('Conférence 2026', (new ActiniteClient('fr_FR'))->byId('10')->title);
        $this->assertNull($french->byRef('speaker.ada')->biography);
    }

    public function test_locale_neutral_content_is_not_used_as_fallback(): void
    {
        DB::table('ac_published_content')->insert([
            'node_id' => 63, 'field' => 'biography', 'locale' => null, 'content' => 'Neutral biography',
        ]);

        $this->assertSame('Mathematician and writer.', (new ActiniteClient('en_GB'))->byRef('speaker.ada')->biography);
        $this->assertNull((new ActiniteClient('fr_FR'))->byRef('speaker.ada')->biography);
    }

    #[DataProvider('unpublishedNodes')]
    public function test_unpublished_nodes_cannot_be_looked_up(string $locale, int $id, string $ref): void
    {
        $client = new ActiniteClient($locale);

        $this->assertNull($client->byId(ActiniteClient::idtostr($id)));
        $this->assertNull($client->byRef($ref));
        $this->assertNull((new ActiniteClient($locale))->byRef($ref));
    }

    public static function unpublishedNodes(): array
    {
        return [
            'published in another locale only' => ['fr_FR', 66, 'speaker.english'],
            'unpublished in English' => ['en_GB', 67, 'speaker.unpublished'],
            'unpublished in French' => ['fr_FR', 67, 'speaker.unpublished'],
            'unsupported locale' => ['de_DE', 62, 'conference.2026'],
        ];
    }

    public function test_relations_do_not_expose_nodes_unpublished_in_the_requested_locale(): void
    {
        $client = new ActiniteClient('fr_FR');
        $conference = $client->byRef('conference.2026');

        $this->assertSame(['Ada Lovelace', 'Grace Hopper'], $conference->speakers->pluck('name')->all());
        $this->assertNull($client->byRef('speaker.english'));
        $this->assertNull($client->byRef('speaker.unpublished'));
        $this->assertSame('Société informatique', $conference->speakers->first()->organisation->first()->name);
    }

    public function test_second_level_relations_also_require_publication(): void
    {
        // A published speaker must not expose an organisation missing from this locale.
        DB::table('ac_published_locales')
            ->where('node_id', 65)->where('locale', 'fr_FR')->delete();

        $speaker = (new ActiniteClient('fr_FR'))->byRef('conference.2026')->speakers->first();

        $this->assertCount(0, $speaker->organisation);
    }

    public function test_reference_and_base_62_lookups_identify_different_nodes(): void
    {
        $this->assertSame('Conference 2025', (new ActiniteClient('en_GB'))->byRef('conference.2025')->title);
        $this->assertSame('Conference 2026', (new ActiniteClient('en_GB'))->byId('10')?->title);
    }

    public function test_base_62_and_reference_lookups_identify_different_nodes(): void
    {
        $this->assertSame('Conference 2026', (new ActiniteClient('en_GB'))->byId('10')->title);
        $this->assertSame('Conference 2025', (new ActiniteClient('en_GB'))->byRef('conference.2025')?->title);
    }
}
