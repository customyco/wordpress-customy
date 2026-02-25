<?php
/**
 * Tests for EDS_Variable_Engine.
 */
class Test_Variable_Engine extends WP_UnitTestCase
{

    private EDS_Variable_Engine $engine;

    public function setUp(): void
    {
        parent::setUp();
        $this->engine = new EDS_Variable_Engine();
    }

    public function test_simple_placeholder_replacement(): void
    {
        $template = ['title' => '{{hero.headline}}'];
        $variables = ['hero' => ['headline' => 'Hello World']];

        $result = $this->engine->process($template, $variables);
        $this->assertEquals('Hello World', $result['title']);
    }

    public function test_nested_placeholder_replacement(): void
    {
        $template = ['color' => '{{brand.primary_color}}'];
        $variables = ['brand' => ['primary_color' => '#6C63FF']];

        $result = $this->engine->process($template, $variables);
        $this->assertEquals('#6C63FF', $result['color']);
    }

    public function test_mixed_string_replacement(): void
    {
        $template = ['editor' => '<p>{{hero.subheadline}}</p>'];
        $variables = ['hero' => ['subheadline' => 'My subtitle']];

        $result = $this->engine->process($template, $variables);
        $this->assertEquals('<p>My subtitle</p>', $result['editor']);
    }

    public function test_generate_id_format(): void
    {
        $id = $this->engine->generate_element_id();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', $id);
    }

    public function test_generate_id_uniqueness(): void
    {
        $ids = [];
        for ($i = 0; $i < 100; $i++) {
            $ids[] = $this->engine->generate_element_id();
        }
        $unique = array_unique($ids);
        $this->assertCount(100, $unique);
    }

    public function test_generate_id_in_template(): void
    {
        $template = ['id' => '{{_generate_id}}'];
        $result = $this->engine->process($template, []);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', $result['id']);
    }

    public function test_missing_variable_returns_empty(): void
    {
        $template = ['title' => '{{missing.variable}}'];
        $result = $this->engine->process($template, []);
        $this->assertEquals('', $result['title']);
    }

    public function test_boolean_variable_type(): void
    {
        $template = ['visible' => '{{section.visible}}'];
        $variables = ['section' => ['visible' => true]];

        $result = $this->engine->process($template, $variables);
        $this->assertTrue($result['visible']);
    }

    public function test_recursive_processing(): void
    {
        $template = [
            'elements' => [
                ['settings' => ['title' => '{{hero.headline}}']]
            ]
        ];
        $variables = ['hero' => ['headline' => 'Test']];

        $result = $this->engine->process($template, $variables);
        $this->assertEquals('Test', $result['elements'][0]['settings']['title']);
    }

    public function test_sanitize_color(): void
    {
        $this->assertEquals('#6c63ff', $this->engine->sanitize('#6C63FF', 'color'));
    }

    public function test_sanitize_boolean(): void
    {
        $this->assertTrue($this->engine->sanitize('true', 'boolean'));
        $this->assertFalse($this->engine->sanitize('false', 'boolean'));
        $this->assertTrue($this->engine->sanitize(1, 'boolean'));
    }
}
