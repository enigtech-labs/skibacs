<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\RegistrationManagementAdmin;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Tests for RegistrationManagementAdmin — render_field_value() and
 * extend_entry(). Exercises the list-view column rendering and the
 * entry-detail note injection.
 *
 * Scenario coverage:
 *  - #26 Registration entry list (render_field_value)
 *  - #34 View Entry Detail extension (extend_entry)
 */
class RegistrationAdminTest extends TestCase
{
    private RegistrationManagementAdmin $sut;
    private \ReflectionClass $ref;

    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'plugin_dir_path' => fn($f) => dirname((string) $f) . '/',
            'esc_html'        => fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'),
            'esc_attr'        => fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'),
            'esc_url'         => fn($s) => (string) $s,
            'admin_url'       => fn($p) => 'https://example.com/wp-admin/' . $p,
            'date_i18n'       => fn($f, $t) => date($f, $t),
            'wp_enqueue_style' => null,
            'wp_enqueue_script' => null,
            'add_action'      => null,
            'add_filter'      => null,
            'add_submenu_page' => null,
        ]);

        $session = $this->buildSession();

        $this->ref = new \ReflectionClass(RegistrationManagementAdmin::class);
        $this->sut = $this->ref->newInstanceWithoutConstructor();

        // Inject session
        $this->setProperty('session', $session);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function buildSession(): object
    {
        $raw = [
            'priv_ski'   => ['field_id' => 130],
            'priv_sb'    => ['field_id' => 131],
            'multi_ski'  => ['field_id' => 132],
            'multi_sb'   => ['field_id' => 133],
            'discipline' => ['field_id' => 15],
            'member_name' => ['field_id' => 96],
        ];
        $fc = new FieldMetaCollection($raw);

        return new class($fc) {
            public $fields;
            public function __construct($fc) { $this->fields = $fc; }
        };
    }

    private function setProperty(string $name, $value): void
    {
        $cursor = $this->ref;
        while ($cursor) {
            if ($cursor->hasProperty($name)) {
                $p = $cursor->getProperty($name);
                $p->setAccessible(true);
                $p->setValue($this->sut, $value);
                return;
            }
            $cursor = $cursor->getParentClass();
        }
        throw new \RuntimeException("Property {$name} not found");
    }

    private function invokeMethod(string $name, array $args = [])
    {
        $cursor = $this->ref;
        while ($cursor) {
            if ($cursor->hasMethod($name)) {
                $m = $cursor->getMethod($name);
                $m->setAccessible(true);
                return $m->invokeArgs($this->sut, $args);
            }
            $cursor = $cursor->getParentClass();
        }
        throw new \RuntimeException("Method {$name} not found");
    }

    private function captureRender(string $fname, array $entry, array $fid_map = []): string
    {
        ob_start();
        $this->invokeMethod('render_field_value', [$fname, [], $entry, $fid_map]);
        return ob_get_clean();
    }

    // ------------------------------------------------------------------
    // render_field_value — scenario #26
    // ------------------------------------------------------------------

    public function test_lesson_column_shows_resolved_label(): void
    {
        $entry = ['130' => 'Sat Jan 10, 1:00-3:15 PM', '131' => '', '132' => '', '133' => ''];
        $output = $this->captureRender('lesson', $entry);

        $this->assertSame('[priv_ski] Sat Jan 10, 1:00-3:15 PM', $output);
    }

    public function test_lesson_column_strips_pipe(): void
    {
        $entry = ['130' => 'Sat Jan 10|320', '131' => '', '132' => '', '133' => ''];
        $output = $this->captureRender('lesson', $entry);

        $this->assertSame('[priv_ski] Sat Jan 10', $output);
    }

    public function test_lesson_column_empty_when_nothing_selected(): void
    {
        $entry = ['130' => '', '131' => '', '132' => '', '133' => ''];
        $output = $this->captureRender('lesson', $entry);

        $this->assertSame('', $output);
    }

    public function test_discipline_column_renders_value(): void
    {
        $entry = ['15' => 'Alpine Skiing'];
        $output = $this->captureRender('discipline', $entry, ['discipline' => '15']);

        $this->assertSame('Alpine Skiing', $output);
    }

    public function test_priv_ski_column_strips_pipe(): void
    {
        $entry = ['130' => 'Sat AM|250'];
        $output = $this->captureRender('priv_ski', $entry, ['priv_ski' => '130']);

        $this->assertSame('Sat AM', $output);
    }

    public function test_date_created_formats_timestamp(): void
    {
        $entry = ['date_created' => '2026-01-15 20:30:00'];
        $output = $this->captureRender('date_created', $entry);

        $this->assertStringContainsString('2026', $output);
        $this->assertStringContainsString('01', $output);
    }

    public function test_date_created_empty_outputs_nothing(): void
    {
        $entry = ['date_created' => ''];
        $output = $this->captureRender('date_created', $entry);

        $this->assertSame('', $output);
    }

    // ------------------------------------------------------------------
    // extend_entry — scenario #34
    // ------------------------------------------------------------------

    public function test_extend_entry_injects_notes(): void
    {
        // Stub GFFormsModel
        if (!class_exists('GFFormsModel')) {
            eval('class GFFormsModel { public static $notes = []; public static function get_lead_notes($id) { return self::$notes; } }');
        }

        $note = (object) [
            'date_created' => '2026-01-15 20:30:00',
            'user_name'    => 'admin',
            'value'        => 'Test note body',
        ];
        \GFFormsModel::$notes = [$note];

        $entry = ['id' => 42];
        $result = $this->invokeMethod('extend_entry', [$entry]);

        $this->assertArrayHasKey('notes', $result);
        $this->assertStringContainsString('Test note body', $result['notes']);
        $this->assertStringContainsString('admin', $result['notes']);

        \GFFormsModel::$notes = [];
    }

    public function test_extend_entry_no_notes_returns_unchanged(): void
    {
        if (!class_exists('GFFormsModel')) {
            eval('class GFFormsModel { public static $notes = []; public static function get_lead_notes($id) { return self::$notes; } }');
        }

        \GFFormsModel::$notes = [];
        $entry = ['id' => 42];
        $result = $this->invokeMethod('extend_entry', [$entry]);

        $this->assertArrayNotHasKey('notes', $result);
    }

    public function test_extend_entry_zero_id_returns_unchanged(): void
    {
        $entry = ['id' => 0];
        $result = $this->invokeMethod('extend_entry', [$entry]);

        $this->assertArrayNotHasKey('notes', $result);
    }

    public function test_extend_entry_multiple_notes_joined(): void
    {
        if (!class_exists('GFFormsModel')) {
            eval('class GFFormsModel { public static $notes = []; public static function get_lead_notes($id) { return self::$notes; } }');
        }

        \GFFormsModel::$notes = [
            (object) ['date_created' => '2026-01-15 10:00:00', 'user_name' => 'alice', 'value' => 'First note'],
            (object) ['date_created' => '2026-01-16 11:00:00', 'user_name' => 'bob',   'value' => 'Second note'],
        ];

        $entry = ['id' => 99];
        $result = $this->invokeMethod('extend_entry', [$entry]);

        $this->assertStringContainsString('First note', $result['notes']);
        $this->assertStringContainsString('Second note', $result['notes']);
        $this->assertStringContainsString("\n", $result['notes']);

        \GFFormsModel::$notes = [];
    }
}
