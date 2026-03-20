<?php

namespace Actinity\Tests\Unit;

use Actinity\ActiniteClient\ActiniteClient;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class BasicTest extends TestCase
{
    use DatabaseMigrations;

    private $actinite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actinite = new ActiniteClient;
    }

    public function test_it_works()
    {
        $this->assertNotNull($this->actinite->get(2));
        $this->assertEquals('Home', $this->actinite->get(2)->label);
    }

    public function test_a_non_existent_node_is_null()
    {
        $this->assertNull($this->actinite->get(-1));
    }

    public function test_navigation_can_be_fetched()
    {
        $this->assertCount(3, $this->actinite->query('parent=1')->collect());
    }

    public function test_a_node_can_be_translated()
    {
        $this->actinite->setLocale('fr_FR');
        $this->assertEquals('À propos', $this->actinite->get(3)->label);
    }

    public function test_a_node_can_be_overriden_in_a_locale()
    {
        $this->actinite->setLocale('en_AU');
        $this->assertEquals('Aboutwozza', $this->actinite->get(3)->label);
    }

    public function test_a_node_can_inherit_in_a_locale()
    {
        $this->actinite->setLocale('en_US');
        $this->assertEquals('About us', $this->actinite->get(3)->label);
    }

    public function test_a_node_can_be_missing_in_a_locale()
    {
        $this->actinite->setLocale('fr_BE');
        $this->assertCount(2, $this->actinite->query('parent=1')->collect());
        $this->assertNull($this->actinite->get(3));
    }
}
