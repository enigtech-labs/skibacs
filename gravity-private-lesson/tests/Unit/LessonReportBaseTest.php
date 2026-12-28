<?php

namespace Tests\Unit;

use skibacs\coaching\LessonReportBase;

/**
 * Tests for the helpers shared by every lesson report.
 *
 * Uses LessonSummaryReport as a representative concrete subclass so we can
 * reach the protected helpers via reflection without instantiating the
 * abstract base class directly.
 */
class LessonReportBaseTest extends ReportTestCase
{
    private function instance()
    {
        return $this->instantiateReport(
            \skibacs\coaching\LessonSummaryReport::class,
            $this->buildSession()
        );
    }

    public function test_extract_household_lesson_returns_priv_ski_when_filled(): void
    {
        $sut = $this->instance();
        $entry = $this->entryWithSingleStudent();

        $info = $this->invoke($sut, 'extract_household_lesson', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertSame('priv_ski', $info['select']);
        $this->assertSame('Sat Jan 10, 1:00-3:15 PM', $info['label']);
        $this->assertSame('single-day', $info['duration']);
        $this->assertSame('ski', $info['sport']);
    }

    public function test_extract_household_lesson_handles_multi_sb(): void
    {
        $sut = $this->instance();
        $entry = $this->entryWithSingleStudent([
            '130' => '',
            '133' => 'Multi-day SB Beginner',
        ]);

        $info = $this->invoke($sut, 'extract_household_lesson', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertSame('multi_sb', $info['select']);
        $this->assertSame('multi-day', $info['duration']);
        $this->assertSame('snowboard', $info['sport']);
    }

    public function test_extract_household_lesson_strips_pipe_value(): void
    {
        $sut = $this->instance();
        $entry = $this->entryWithSingleStudent([
            '130' => 'Sat Jan 10, 1:00-3:15 PM|320',
        ]);

        $info = $this->invoke($sut, 'extract_household_lesson', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertSame('Sat Jan 10, 1:00-3:15 PM', $info['label']);
    }

    public function test_extract_household_lesson_returns_empty_when_no_select(): void
    {
        $sut = $this->instance();
        $entry = $this->entryWithSingleStudent([
            '130' => '',
            '131' => '',
            '132' => '',
            '133' => '',
        ]);

        $info = $this->invoke($sut, 'extract_household_lesson', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertSame(['select' => '', 'label' => '', 'duration' => '', 'sport' => ''], $info);
    }

    public function test_is_waitlist_label_is_case_insensitive(): void
    {
        $sut = $this->instance();
        $this->assertTrue($this->invoke($sut, 'is_waitlist_label', ['Saturday Waitlist']));
        $this->assertTrue($this->invoke($sut, 'is_waitlist_label', ['waitlist - 3:15 pm']));
        $this->assertFalse($this->invoke($sut, 'is_waitlist_label', ['Sat Jan 10, 1:00-3:15 PM']));
        $this->assertFalse($this->invoke($sut, 'is_waitlist_label', ['']));
    }

    public function test_extract_member_name_combines_first_and_last(): void
    {
        $sut = $this->instance();
        $entry = $this->entryWithSingleStudent();

        $name = $this->invoke($sut, 'extract_member_name', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertSame('Pat Doe', $name);
    }

    public function test_iterate_students_skips_unfilled_rows(): void
    {
        $sut = $this->instance();

        // num_students claims 2 but the second student is blank
        $entry = $this->entryWithSingleStudent(['89' => 2]);

        $rows = $this->invoke($sut, 'iterate_students', [
            $entry,
            $this->getSessionFields($sut),
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame('Sam Doe', $rows[0]['name']);
    }

    private function getSessionFields($sut)
    {
        $ref = new \ReflectionClass($sut);
        while ($ref) {
            if ($ref->hasProperty('session')) {
                $p = $ref->getProperty('session');
                $p->setAccessible(true);
                return $p->getValue($sut)->fields;
            }
            $ref = $ref->getParentClass();
        }
        throw new \RuntimeException('session not found');
    }
}
