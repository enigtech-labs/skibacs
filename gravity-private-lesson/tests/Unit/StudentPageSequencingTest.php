<?php

namespace Tests\Unit;

/**
 * Student-page sequencing contract for the canonical private-lesson form.
 *
 * A registration must collect Student 1, then Student 2, then Student 3, and so
 * on up to the five-student household maximum: the student pages must appear in
 * ascending student order, each page must be gated on the student count, and no
 * student page may be skipped or reordered.
 *
 * The contract is asserted against the built sample form, which has the same
 * fields, pages and conditions as the form that is deployed.
 *
 * Source authority: user requirement "three-person lesson collects Student 1,
 * then Student 2, then Student 3"; deployed form 33.
 */
class StudentPageSequencingTest extends TestCase
{
    /** Student name field ids, in required student order. */
    private const STUDENT_NAME_FIELD_IDS = [1 => 71, 2 => 271, 3 => 471, 4 => 671, 5 => 871];

    /** Page-break field ids that open each student page, in required order. */
    private const STUDENT_PAGE_BREAK_IDS = [1 => 95, 2 => 295, 3 => 495, 4 => 695, 5 => 895];

    /** The "Number of Students" field every student page is gated on. */
    private const STUDENT_COUNT_FIELD_ID = 89;

    private static ?array $form = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 2);
        $artifact = $root . '/build/form/private-lesson-autogen.json';


        $raw = file_get_contents($artifact);
        if ($raw === false) {
            self::fail('canonical generated form artifact is unreadable: ' . $artifact);
        }

        $decoded = json_decode($raw, true);
        self::$form = $decoded['0'] ?? null;
        if (!is_array(self::$form) || empty(self::$form['fields'])) {
            self::fail('canonical generated form artifact has no fields');
        }
    }

    /**
     * Assign each field the page it belongs to, exactly as Gravity Forms does:
     * a page-break field opens the page that follows it, and every field after
     * the break belongs to that page until the next break.
     *
     * @return array<int, int> field id => page number
     */
    private function pageNumbers(): array
    {
        $pages = [];
        $page = 1;
        foreach (self::$form['fields'] as $field) {
            if (($field['type'] ?? '') === 'page') {
                $page++;
            }
            $pages[(int) $field['id']] = $page;
        }

        return $pages;
    }

    /**
     * @return array<int, array> field id => field
     */
    private function fieldsById(): array
    {
        $fields = [];
        foreach (self::$form['fields'] as $field) {
            $fields[(int) $field['id']] = $field;
        }

        return $fields;
    }

    public function test_lesson_conditional_values_match_discipline_choices(): void
    {
        $fields = $this->fieldsById();
        $disciplineValues = array_column($fields[129]['choices'], 'value');
        $expected = [
            130 => 'Alpine Skiing (Single-day Private)',
            131 => 'Snowboarding (Single-day Private)',
            132 => 'Alpine Skiing (Household Group)',
            133 => 'Snowboarding (Household Group)',
        ];

        foreach ($expected as $fieldId => $disciplineValue) {
            $rules = $fields[$fieldId]['conditionalLogic']['rules'] ?? [];
            $this->assertSame($disciplineValue, $rules[0]['value'] ?? null);
            $this->assertContains($disciplineValue, $disciplineValues);
        }
    }

    /**
     * The student pages a given student count makes visible, in page order,
     * evaluated through each page break's own conditional logic.
     *
     * @return int[] student numbers, in the order they are presented
     */
    private function visibleStudentsFor(int $count): array
    {
        $visible = [];
        foreach (self::$form['fields'] as $field) {
            if (($field['type'] ?? '') !== 'page') {
                continue;
            }
            $student = array_search((int) $field['id'], self::STUDENT_PAGE_BREAK_IDS, true);
            if ($student === false) {
                continue;
            }

            $logic = $field['conditionalLogic'] ?? null;
            $this->assertIsArray($logic, "student page {$student} must be gated by conditional logic");
            $this->assertSame('show', $logic['actionType']);
            $this->assertSame('all', $logic['logicType']);

            $shown = true;
            foreach ($logic['rules'] as $rule) {
                $this->assertSame(
                    (string) self::STUDENT_COUNT_FIELD_ID,
                    (string) $rule['fieldId'],
                    "student page {$student} must be gated on the student count field"
                );
                $this->assertSame('>', $rule['operator']);
                $shown = $shown && $count > (int) $rule['value'];
            }

            if ($shown) {
                $visible[] = $student;
            }
        }

        return $visible;
    }

    public function testStudentNameFieldsKeepTheirIdsAndAscendingOrder(): void
    {
        $order = [];
        foreach (self::$form['fields'] as $field) {
            $label = $field['label'] ?? '';
            if (is_string($label) && strpos($label, 'Student Name (') === 0) {
                $order[] = [(int) $field['id'], $label];
            }
        }

        $this->assertSame([
            [71, 'Student Name (1)'],
            [271, 'Student Name (2)'],
            [471, 'Student Name (3)'],
            [671, 'Student Name (4)'],
            [871, 'Student Name (5)'],
        ], $order, 'student name fields must stay in ascending student order with stable ids');
    }

    public function testEachStudentOccupiesItsOwnPageInAscendingOrder(): void
    {
        $pages = $this->pageNumbers();

        $previous = 0;
        foreach (self::STUDENT_NAME_FIELD_IDS as $student => $fieldId) {
            $this->assertArrayHasKey($fieldId, $pages, "student {$student} name field must exist");
            $page = $pages[$fieldId];
            $this->assertGreaterThan(
                $previous,
                $page,
                "student {$student} must be collected after student " . ($student - 1)
            );
            $this->assertSame(
                $page,
                $pages[self::STUDENT_PAGE_BREAK_IDS[$student]],
                "student {$student} must be opened by its own page break"
            );
            $previous = $page;
        }

        $this->assertGreaterThan(
            $pages[self::STUDENT_COUNT_FIELD_ID],
            $pages[self::STUDENT_NAME_FIELD_IDS[1]],
            'the student count must be collected before the first student page'
        );
    }

    public function testStudentCountDrivesWhichStudentPagesAreCollected(): void
    {
        $this->assertSame([1], $this->visibleStudentsFor(1));
        $this->assertSame([1, 2], $this->visibleStudentsFor(2));
        $this->assertSame([1, 2, 3], $this->visibleStudentsFor(3));
        $this->assertSame([1, 2, 3, 4], $this->visibleStudentsFor(4));
        $this->assertSame([1, 2, 3, 4, 5], $this->visibleStudentsFor(5));
    }

    public function testStudentPagesAreGatedOnStrictlyIncreasingThresholds(): void
    {
        $fields = $this->fieldsById();

        foreach (self::STUDENT_PAGE_BREAK_IDS as $student => $breakId) {
            $rules = $fields[$breakId]['conditionalLogic']['rules'];
            $this->assertCount(1, $rules, "student page {$student} must carry exactly one gate");
            $this->assertSame(
                $student - 1,
                (int) $rules[0]['value'],
                "student page {$student} must be shown once the student count exceeds " . ($student - 1)
            );
        }
    }

    public function testStudentPageFieldsKeepTheirGeneratedIdOffsets(): void
    {
        $fields = $this->fieldsById();

        // Student 1 input 71 and student 3 input 471 are bound by the deployed
        // entry schema and must never be renumbered.
        foreach ([71, 471] as $fieldId) {
            $this->assertArrayHasKey($fieldId, $fields);
            $this->assertSame('name', $fields[$fieldId]['type']);
            $inputIds = array_map(
                static function ($input) {
                    return (string) $input['id'];
                },
                $fields[$fieldId]['inputs']
            );
            $this->assertContains($fieldId . '.3', $inputIds, "field {$fieldId} must keep its first-name input");
        }

        foreach (self::STUDENT_NAME_FIELD_IDS as $student => $fieldId) {
            $this->assertSame(
                71 + (($student - 1) * 200),
                $fieldId,
                "student {$student} name field must keep its generated id offset"
            );
        }
    }
}
