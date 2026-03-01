<?php
/**
 * Tests for EDS_Conditional_Engine.
 */
class Test_Conditional_Engine extends WP_UnitTestCase
{

    private EDS_Conditional_Engine $engine;

    public function setUp(): void
    {
        parent::setUp();
        $this->engine = new EDS_Conditional_Engine();
    }

    public function test_removes_element_when_condition_false(): void
    {
        $template = [
            [
                'id' => '1',
                'elType' => 'widget',
                '__condition' => '{{hero.show_video}}',
                'elements' => [],
            ],
        ];
        $variables = ['hero' => ['show_video' => false]];

        $result = $this->engine->evaluate($template, $variables);
        $this->assertEmpty($result);
    }

    public function test_keeps_element_when_condition_true(): void
    {
        $template = [
            [
                'id' => '1',
                'elType' => 'container',
                '__condition' => '{{features.visible}}',
                'elements' => [],
            ],
        ];
        $variables = ['features' => ['visible' => true]];

        $result = $this->engine->evaluate($template, $variables);
        $this->assertCount(1, $result);
    }

    public function test_removes_condition_key_from_output(): void
    {
        $template = [
            [
                'id' => '1',
                'elType' => 'container',
                '__condition' => '{{features.visible}}',
                'elements' => [],
            ],
        ];
        $variables = ['features' => ['visible' => true]];

        $result = $this->engine->evaluate($template, $variables);
        $this->assertArrayNotHasKey('__condition', $result[0]);
    }

    public function test_processes_nested_elements(): void
    {
        $template = [
            [
                'id' => '1',
                'elType' => 'container',
                'elements' => [
                    [
                        'id' => '2',
                        'elType' => 'widget',
                        '__condition' => '{{hero.show_video}}',
                        'elements' => [],
                    ],
                    [
                        'id' => '3',
                        'elType' => 'widget',
                        'elements' => [],
                    ],
                ],
            ],
        ];
        $variables = ['hero' => ['show_video' => false]];

        $result = $this->engine->evaluate($template, $variables);
        $this->assertCount(1, $result[0]['elements']);
        $this->assertEquals('3', $result[0]['elements'][0]['id']);
    }

    public function test_check_boolean_truthy(): void
    {
        $this->assertTrue($this->engine->check('{{v}}', ['v' => true]));
        $this->assertFalse($this->engine->check('{{v}}', ['v' => false]));
        $this->assertFalse($this->engine->check('{{v}}', ['v' => null]));
    }

    public function test_check_equality_operator(): void
    {
        $this->assertTrue($this->engine->check('{{v}} == active', ['v' => 'active']));
        $this->assertFalse($this->engine->check('{{v}} == active', ['v' => 'inactive']));
    }

    public function test_check_inequality_operator(): void
    {
        $this->assertTrue($this->engine->check('{{v}} != 0', ['v' => 5]));
    }

    public function test_check_greater_than(): void
    {
        $this->assertTrue($this->engine->check('{{v}} > 3', ['v' => 5]));
        $this->assertFalse($this->engine->check('{{v}} > 5', ['v' => 3]));
    }
}
