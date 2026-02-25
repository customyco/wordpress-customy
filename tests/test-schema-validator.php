<?php
/**
 * Tests for EDS_Schema_Validator.
 */
class Test_Schema_Validator extends WP_UnitTestCase
{

    private EDS_Schema_Validator $validator;

    public function setUp(): void
    {
        parent::setUp();
        $this->validator = new EDS_Schema_Validator();
    }

    private function get_simple_schema(): array
    {
        return [
            'headline' => [
                'type' => 'text',
                'label' => 'Headline',
                'required' => true,
                'max_length' => 80,
            ],
            'color' => [
                'type' => 'color',
                'label' => 'Color',
                'default' => '#000000',
                'required' => true,
            ],
            'url' => [
                'type' => 'url',
                'label' => 'URL',
            ],
            'visible' => [
                'type' => 'boolean',
                'label' => 'Visible',
                'default' => true,
            ],
        ];
    }

    public function test_valid_variables_pass(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [
            'headline' => 'Hello World',
            'color' => '#FF6B35',
            'url' => 'https://example.com',
            'visible' => true,
        ];

        $result = $this->validator->validate($variables, $schema);
        $this->assertTrue($result);
    }

    public function test_missing_required_field_fails(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [
            'color' => '#FF6B35',
            // headline is missing but required
        ];

        $result = $this->validator->validate($variables, $schema);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('eds_validation_error', $result->get_error_code());
    }

    public function test_invalid_color_fails(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [
            'headline' => 'Test',
            'color' => 'not-a-color',
        ];

        $result = $this->validator->validate($variables, $schema);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_valid_color_passes(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [
            'headline' => 'Test',
            'color' => '#abc',
        ];

        $result = $this->validator->validate($variables, $schema);
        $this->assertTrue($result);
    }

    public function test_max_length_exceeded_fails(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [
            'headline' => str_repeat('a', 81), // exceeds max_length 80
            'color' => '#000000',
        ];

        $result = $this->validator->validate($variables, $schema);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_apply_defaults(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [];

        $result = $this->validator->apply_defaults($variables, $schema);
        $this->assertEquals('#000000', $result['color']);
        $this->assertTrue($result['visible']);
    }

    public function test_apply_defaults_does_not_overwrite_existing(): void
    {
        $schema = $this->get_simple_schema();
        $variables = ['color' => '#FF0000'];

        $result = $this->validator->apply_defaults($variables, $schema);
        $this->assertEquals('#FF0000', $result['color']);
    }

    public function test_get_missing_required(): void
    {
        $schema = $this->get_simple_schema();
        $variables = [];

        $missing = $this->validator->get_missing_required($variables, $schema);
        $this->assertContains('headline', $missing);
        $this->assertContains('color', $missing);
    }

    public function test_group_validation(): void
    {
        $schema = [
            'hero' => [
                'type' => 'group',
                'label' => 'Hero',
                'children' => [
                    'headline' => ['type' => 'text', 'required' => true],
                ],
            ],
        ];
        $variables = ['hero' => []]; // missing required headline

        $result = $this->validator->validate($variables, $schema);
        $this->assertInstanceOf(WP_Error::class, $result);
    }
}
