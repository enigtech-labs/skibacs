<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use skibacs\coaching\LessonCatalog;
use skibacs\coaching\AbilitySummaryReport;
use skibacs\coaching\AgeSummaryReport;
use skibacs\coaching\ClassReport;
use skibacs\coaching\LessonDetailReport;
use skibacs\coaching\LessonSummaryReport;
use skibacs\coaching\SignupReport;
use skibacs\coaching\WaitListReport;

/**
 * One regression test per report class.
 *
 * These exercise extract_row_data() (and process_rows() / initialize_extraction()
 * where applicable) directly via reflection so we bypass GFAPI::get_entries.
 * Each test uses a hand-built $entry whose field IDs match the map in
 * ReportTestCase::defaultFieldMap().
 */
class ReportsTest extends ReportTestCase
{
    public function test_signup_render_preserves_exact_slot_without_exposing_it_in_delivery(): void
    {
        Functions\stubs([
            'get_option' => function () {
                return [
                    ['slug' => 'ski', 'select' => 'priv_ski', 'label' => 'Same', 'time_slot' => 'Saturday Afternoon'],
                    ['slug' => 'sb', 'select' => 'priv_sb', 'label' => 'Same', 'time_slot' => 'Sunday Morning'],
                ];
            },
            'admin_url' => function ($path) { return $path; },
            'add_query_arg' => function ($args, $url) { return $url; },
            '__' => function ($text) { return $text; },
            'esc_html' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'esc_attr' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'esc_url' => function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); },
            'wp_json_encode' => function ($value) { return json_encode($value); },
        ]);
        LessonCatalog::reset();
        \GFAPI::reset();
        \GFAPI::$next_entries = [
            $this->entryWithSingleStudent(['130' => 'Same']),
            $this->entryWithSingleStudent(['130' => '', '131' => 'Same']),
        ];
        $report = $this->instantiateReport(SignupReport::class, $this->buildSession(), [
            'title' => 'Signups', 'slug' => 'pl-report', 'report_key' => 'signup_report', 'form_id' => 1,
        ]);
        try {
            ob_start();
            $report->render(null, null);
            $html = ob_get_clean();
            $this->assertStringContainsString('data-slots="[&quot;Saturday Afternoon&quot;,&quot;Sunday Morning&quot;]"', $html);
            $this->assertStringNotContainsString('_report_time_slot', $html);
            $this->assertStringNotContainsString('_report_time_slot', $report->get_csv_content(null, null));
        } finally {
            \GFAPI::reset();
            LessonCatalog::reset();
        }
    }

    // ---------------------------------------------------------------------
    // LessonSummaryReport
    // ---------------------------------------------------------------------

    public function test_summary_tally_aggregates_households_and_students(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(LessonSummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $this->invoke($sut, 'extract_row_data', [$this->entryWithTwoStudents()]);

        $second = array_replace($this->entryWithSingleStudent(), [
            'id' => '102',
            '96.3' => 'Jane',
            '71.3' => 'Mia',
        ]);
        $this->invoke($sut, 'extract_row_data', [$second]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);

        $this->assertCount(1, $rows, 'Both entries share the same lesson label');
        $this->assertSame('priv_ski', $rows[0]->select);
        $this->assertSame('Sat Jan 10, 1:00-3:15 PM', $rows[0]->lesson_label);
        $this->assertSame(2, $rows[0]->household_count);
        $this->assertSame(3, $rows[0]->student_count);
    }

    public function test_summary_skips_entries_without_lesson(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(LessonSummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $blank = $this->entryWithSingleStudent(['130' => '']);
        $this->invoke($sut, 'extract_row_data', [$blank]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);
        $this->assertSame([], $rows);
    }

    // ---------------------------------------------------------------------
    // LessonDetailReport
    // ---------------------------------------------------------------------

    public function test_detail_emits_one_row_per_student(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(LessonDetailReport::class, $session);

        $rows = $this->invoke($sut, 'extract_row_data', [$this->entryWithTwoStudents()]);

        $this->assertCount(2, $rows);
        $this->assertSame('Sam Doe', $rows[0]->student_name);
        $this->assertSame('Alex Doe', $rows[1]->student_name);
        $this->assertSame('Pat Doe', $rows[0]->member_name);
        $this->assertSame('Sat Jan 10, 1:00-3:15 PM', $rows[0]->lesson_label);
    }

    public function test_detail_sorts_by_label_then_member_then_index(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(LessonDetailReport::class, $session);

        $rows = [
            (object) ['lesson_label' => 'Sun', 'member_name' => 'Alpha', 'student_index' => 1, 'student_name' => 'A'],
            (object) ['lesson_label' => 'Sat', 'member_name' => 'Bravo', 'student_index' => 2, 'student_name' => 'B'],
            (object) ['lesson_label' => 'Sat', 'member_name' => 'Bravo', 'student_index' => 1, 'student_name' => 'C'],
        ];

        $sorted = $this->invoke($sut, 'process_rows', [$rows]);

        $this->assertSame(['C', 'B', 'A'], array_map(fn($r) => $r->student_name, $sorted));
    }

    // ---------------------------------------------------------------------
    // SignupReport
    // ---------------------------------------------------------------------

    public function test_signup_report_emits_one_row_per_entry_and_preserves_recorded_count(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(SignupReport::class, $session);

        $entry = $this->entryWithTwoStudents([
            '89' => 1,
            '52' => '555-123-4567',
        ]);
        $rows = $this->invoke($sut, 'extract_row_data', [$entry]);

        $this->assertCount(1, $rows);
        $this->assertSame('Private', $rows[0]->lesson_group);
        $this->assertSame('Pat Doe', $rows[0]->member_name);
        $this->assertSame('555-123-4567', $rows[0]->contact_phone);
        $this->assertSame(1, $rows[0]->recorded_student_count);
        $this->assertSame('Sam Doe', $rows[0]->student_1_name);
        $this->assertSame('Alex Doe', $rows[0]->student_2_name);
    }

    public function test_signup_report_excludes_waitlist(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(SignupReport::class, $session);

        $entry = $this->entryWithSingleStudent(['130' => 'Sat Waitlist']);
        $rows = $this->invoke($sut, 'extract_row_data', [$entry]);

        $this->assertSame([], $rows);
    }

    public function test_signup_report_groups_private_before_household_and_sorts_dates(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(SignupReport::class, $session);

        $household_later = $this->entryWithSingleStudent([
            '130' => '',
            '133' => 'Sat Jan 31, 1:00-3:15 PM (3 weeks)',
        ]);
        $household_missing = $this->entryWithSingleStudent([
            '130' => '',
            '133' => 'Household Waitlist',
        ]);
        $private_later = $this->entryWithSingleStudent([
            '130' => 'Sun Jan 18, 1:15-3:30 PM',
        ]);
        $private_earlier = $this->entryWithSingleStudent([
            '130' => 'Sat Jan 10, 1:00-3:15 PM',
        ]);
        $household_missing = $this->entryWithSingleStudent([
            '130' => '',
            '133' => 'No parseable date',
        ]);

        $rows = [];
        foreach ([$household_later, $private_later, $household_missing, $private_earlier] as $entry) {
            $rows = array_merge($rows, $this->invoke($sut, 'extract_row_data', [$entry]));
        }
        $sorted = $this->invoke($sut, 'process_rows', [$rows]);

        $this->assertSame(
            ['Private', 'Private', 'Household', 'Household'],
            array_map(fn($row) => $row->lesson_group, $sorted)
        );
        $this->assertSame(
            'Sat Jan 10, 1:00-3:15 PM',
            $sorted[0]->lesson_date_time
        );
        $this->assertSame(
            'No parseable date',
            $sorted[count($sorted) - 1]->lesson_date_time
        );
    }

    // ---------------------------------------------------------------------
    // ClassReport (excludes waitlist)
    // ---------------------------------------------------------------------

    public function test_class_report_excludes_waitlist_label(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(ClassReport::class, $session);

        $waitlist = $this->entryWithSingleStudent(['130' => 'Sat Waitlist 1:00 PM']);
        $rows = $this->invoke($sut, 'extract_row_data', [$waitlist]);
        $this->assertSame([], $rows);
    }

    public function test_class_report_includes_normal_lesson(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(ClassReport::class, $session);

        $rows = $this->invoke($sut, 'extract_row_data', [$this->entryWithSingleStudent()]);

        $this->assertCount(1, $rows);
        $this->assertSame('Sam Doe', $rows[0]->student_name);
    }

    // ---------------------------------------------------------------------
    // AbilitySummaryReport
    // ---------------------------------------------------------------------

    public function test_ability_summary_tallies_per_label_and_level(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(AbilitySummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $this->invoke($sut, 'extract_row_data', [$this->entryWithTwoStudents()]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);

        $this->assertCount(2, $rows);
        $byKey = [];
        foreach ($rows as $r) {
            $byKey[$r->lesson_label . '|' . $r->ability_level] = $r->student_count;
        }
        $this->assertSame(1, $byKey['Sat Jan 10, 1:00-3:15 PM|Intermediate']);
        $this->assertSame(1, $byKey['Sat Jan 10, 1:00-3:15 PM|Beginner']);
    }

    public function test_ability_summary_uses_unspecified_for_blank_ability(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(AbilitySummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $entry = $this->entryWithSingleStudent(['28' => '']);
        $this->invoke($sut, 'extract_row_data', [$entry]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);

        $this->assertCount(1, $rows);
        $this->assertSame('(unspecified)', $rows[0]->ability_level);
    }

    public function test_ability_summary_excludes_waitlist(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(AbilitySummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $entry = $this->entryWithSingleStudent(['130' => 'Sat Waitlist - PM']);
        $this->invoke($sut, 'extract_row_data', [$entry]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);
        $this->assertSame([], $rows);
    }

    // ---------------------------------------------------------------------
    // AgeSummaryReport
    // ---------------------------------------------------------------------

    public function test_age_summary_tallies_per_label_and_age(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(AgeSummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $this->invoke($sut, 'extract_row_data', [$this->entryWithTwoStudents()]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);

        $this->assertCount(2, $rows);
        $buckets = array_map(fn($r) => $r->age_bucket, $rows);
        $this->assertContains('Adult', $buckets);
        // 17-or-younger gets folded with the explicit student_age
        $this->assertContains('17 or younger / age 12', $buckets);
    }

    public function test_age_summary_excludes_waitlist(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(AgeSummaryReport::class, $session);

        $this->invoke($sut, 'initialize_extraction');
        $entry = $this->entryWithSingleStudent(['130' => 'Saturday Waitlist']);
        $this->invoke($sut, 'extract_row_data', [$entry]);

        $rows = $this->invoke($sut, 'process_rows', [[]]);
        $this->assertSame([], $rows);
    }

    // ---------------------------------------------------------------------
    // WaitListReport
    // ---------------------------------------------------------------------

    public function test_waitlist_report_keeps_only_waitlist_entries(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(WaitListReport::class, $session);

        $waitlist = $this->entryWithSingleStudent(['130' => 'Sat Waitlist 3:15 PM']);
        $rows = $this->invoke($sut, 'extract_row_data', [$waitlist]);

        $this->assertCount(1, $rows);
        $this->assertSame('Sam Doe', $rows[0]->student_name);
        $this->assertSame('Sat Waitlist 3:15 PM', $rows[0]->lesson_label);
    }

    public function test_waitlist_report_drops_non_waitlist_entries(): void
    {
        $session = $this->buildSession();
        $sut = $this->instantiateReport(WaitListReport::class, $session);

        $rows = $this->invoke($sut, 'extract_row_data', [$this->entryWithSingleStudent()]);
        $this->assertSame([], $rows);
    }
}
