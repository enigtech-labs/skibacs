<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\core\FieldMetaCollection;

/**
 * Shared scaffolding for report unit tests.
 *
 * Each concrete report test instantiates its report class without invoking
 * the parent constructor (which calls plugin_dir_path()), wires a fake
 * session with a FieldMetaCollection, and invokes extract_row_data() /
 * process_rows() through reflection.
 */
abstract class ReportTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Functions\stubs([
            'plugin_dir_path' => function ($f) { return dirname((string) $f) . '/'; },
        ]);

        if (!defined('PL_PLUGIN_DIR')) {
            define('PL_PLUGIN_DIR', dirname(__DIR__, 2) . '/');
        }
    }

    /**
     * Default field map used by all report tests. Field IDs are arbitrary
     * but must match the values in the synthetic $entry rows.
     */
    protected function defaultFieldMap(): array
    {
        return [
            'email'         => 2,
            'discipline'    => 15,
            'member_name'   => 96,
            'contact_phone' => 52,
            'num_students'  => 89,
            'priv_ski'      => 130,
            'priv_sb'       => 131,
            'multi_ski'     => 132,
            'multi_sb'      => 133,

            // Student 1 (bare short names)
            'student_name'  => 71,
            'age_range'     => 53,
            'student_age'   => 74,
            'birth_date'    => 75,
            'ability_level' => 28,
            'leveling'      => 56,

            // Student 2
            'student_name_2'  => 271,
            'age_range_2'     => 253,
            'student_age_2'   => 274,
            'birth_date_2'    => 275,
            'ability_level_2' => 228,
            'leveling_2'      => 256,
        ];
    }

    /**
     * Build a session-like object exposing ->fields (FieldMetaCollection)
     * and the get_indexed_short_name() helper used by iterate_students().
     */
    protected function buildSession(array $fieldMap = null): object
    {
        $fieldMap = $fieldMap ?? $this->defaultFieldMap();

        $raw = [];
        foreach ($fieldMap as $sn => $fid) {
            $raw[$sn] = ['field_id' => (int) $fid];
        }
        $fc = new FieldMetaCollection($raw);

        return new class($fc) {
            public $fields;
            public function __construct($fc) { $this->fields = $fc; }
            public function get_indexed_short_name(int $index, string $base): string
            {
                return ($index === 1) ? $base : "{$base}_{$index}";
            }
        };
    }

    /**
     * Instantiate the report class without calling the parent constructor
     * (which expects plugin globals), and inject the supplied session.
     */
    protected function instantiateReport(string $class, $session, array $meta = [])
    {
        $ref = new \ReflectionClass($class);
        $obj = $ref->newInstanceWithoutConstructor();

        $cursor = $ref;
        while ($cursor) {
            if ($cursor->hasProperty('session')) {
                $p = $cursor->getProperty('session');
                $p->setAccessible(true);
                $p->setValue($obj, $session);
                break;
            }
            $cursor = $cursor->getParentClass();
        }

        $cursor = $ref;
        while ($cursor) {
            if ($cursor->hasProperty('meta')) {
                $p = $cursor->getProperty('meta');
                $p->setAccessible(true);
                $p->setValue($obj, $meta);
                break;
            }
            $cursor = $cursor->getParentClass();
        }

        return $obj;
    }

    /** Invoke a (possibly protected/private) method. */
    protected function invoke($obj, string $method, array $args = [])
    {
        $ref = new \ReflectionClass($obj);
        $cursor = $ref;
        while ($cursor) {
            if ($cursor->hasMethod($method)) {
                $m = $cursor->getMethod($method);
                $m->setAccessible(true);
                return $m->invokeArgs($obj, $args);
            }
            $cursor = $cursor->getParentClass();
        }
        throw new \RuntimeException("Method {$method} not found on " . get_class($obj));
    }

    /**
     * Build a representative entry where the `priv_ski` lesson was selected
     * and one student is filled in. Override fields as needed in each test.
     */
    protected function entryWithSingleStudent(array $overrides = []): array
    {
        $entry = [
            'id'    => '101',
            '2'     => 'parent@example.com',
            '15'    => 'Alpine Skiing',
            '89'    => 1,
            '96.3'  => 'Pat',
            '96.6'  => 'Doe',
            '130'   => 'Sat Jan 10, 1:00-3:15 PM',
            '131'   => '',
            '132'   => '',
            '133'   => '',
            '71.3'  => 'Sam',
            '71.6'  => 'Doe',
            '53'    => 'Adult',
            '74'    => '',
            '75'    => '',
            '28'    => 'Intermediate',
            '56'    => '',
        ];
        return array_replace($entry, $overrides);
    }

    /** Two-student entry; both rows in the same household priv_ski lesson. */
    protected function entryWithTwoStudents(array $overrides = []): array
    {
        $entry = $this->entryWithSingleStudent([
            '89'   => 2,
            '271.3' => 'Alex',
            '271.6' => 'Doe',
            '253'   => '17 years or younger',
            '274'   => '12',
            '228'   => 'Beginner',
        ]);
        return array_replace($entry, $overrides);
    }
}
