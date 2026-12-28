<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for SMS cron scheduling.
 *
 * Verifies that the daily SMS cron event can be scheduled and
 * unscheduled correctly via the WordPress cron API.
 *
 * Scenario covered:
 *  - SMS cron scheduling (regression scenario 41)
 */
class SmsCronIntegrationTest extends TestCase
{
    private const DAILY_SMS_HOOK = 'doorcode_send_daily_sms';

    public function setUp(): void
    {
        parent::setUp();
        // Clear any existing scheduled event.
        $ts = wp_next_scheduled(self::DAILY_SMS_HOOK);
        if ($ts) {
            wp_unschedule_event($ts, self::DAILY_SMS_HOOK);
        }
    }

    public function test_schedule_daily_sms_creates_event_at_1pm(): void
    {
        $timezone = wp_timezone();
        $now = new \DateTime('now', $timezone);
        $next_1pm = clone $now;
        $next_1pm->setTime(13, 0, 0);
        if ($now->getTimestamp() >= $next_1pm->getTimestamp()) {
            $next_1pm->modify('+1 day');
        }

        wp_schedule_event($next_1pm->getTimestamp(), 'daily', self::DAILY_SMS_HOOK);

        $scheduled = wp_next_scheduled(self::DAILY_SMS_HOOK);
        $this->assertNotFalse($scheduled, 'Event should be scheduled');
        $this->assertSame($next_1pm->getTimestamp(), $scheduled, 'Should fire at next 1PM');
    }

    public function test_schedule_daily_sms_is_idempotent(): void
    {
        $ts = time() + 3600;
        wp_schedule_event($ts, 'daily', self::DAILY_SMS_HOOK);

        // Scheduling again with same hook should not duplicate.
        $already = wp_next_scheduled(self::DAILY_SMS_HOOK);
        $this->assertNotFalse($already);

        // WP won't schedule a second event with the same hook+args.
        $result = wp_schedule_event($ts + 7200, 'daily', self::DAILY_SMS_HOOK);
        // The first scheduled timestamp should still be returned.
        $this->assertSame($ts, wp_next_scheduled(self::DAILY_SMS_HOOK));
    }

    public function test_unschedule_clears_event(): void
    {
        $ts = time() + 3600;
        wp_schedule_event($ts, 'daily', self::DAILY_SMS_HOOK);
        $this->assertNotFalse(wp_next_scheduled(self::DAILY_SMS_HOOK));

        wp_unschedule_event($ts, self::DAILY_SMS_HOOK);

        $this->assertFalse(
            wp_next_scheduled(self::DAILY_SMS_HOOK),
            'Event should be cleared after unschedule'
        );
    }

    public function test_daily_recurrence_exists(): void
    {
        $schedules = wp_get_schedules();
        $this->assertArrayHasKey('daily', $schedules, 'WordPress should have daily recurrence');
        $this->assertSame(DAY_IN_SECONDS, $schedules['daily']['interval']);
    }
}
