<?php

namespace Tests\Integration;

/**
 * Layer 3 integration test for winter/summer form isolation.
 *
 * Verifies that winter (lodge_id=99) and summer (lodge_id=100) booking
 * systems use separate inventories and journal entries without interference,
 * even when operating on identical room types and overlapping date ranges.
 *
 * Scenario covered:
 *  - Winter/summer form isolation (regression scenario 42)
 */
class FormIsolationIntegrationTest extends TestCase
{
    private const WINTER_LODGE_ID = 99;
    private const SUMMER_LODGE_ID = 100;
    private const ROOM_TYPE = 'standard';
    private const REQUESTER = 'isolation_test_user';

    public function test_winter_reserve_does_not_affect_summer_inventory(): void
    {
        $this->seedRoomSpec(self::WINTER_LODGE_ID, self::ROOM_TYPE, 10);
        $this->seedRoomSpec(self::SUMMER_LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::WINTER_LODGE_ID, '2026-07-01', '2026-07-10');
        $this->manager->populate_room_inventory(self::SUMMER_LODGE_ID, '2026-07-01', '2026-07-10');

        // Both start at 10 available.
        $this->assertSame(10, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-07-05'));
        $this->assertSame(10, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-07-05'));

        // Reserve 3 rooms for WINTER only.
        $jid = $this->manager->reserve(
            self::WINTER_LODGE_ID, self::ROOM_TYPE,
            '2026-07-05', '2026-07-07',
            3, self::REQUESTER, 1, 'winter test'
        );
        $this->assertGreaterThan(0, $jid);

        // Winter decremented.
        $this->assertSame(7, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-07-05'));
        $this->assertSame(7, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-07-06'));

        // Summer untouched.
        $this->assertSame(10, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-07-05'));
        $this->assertSame(10, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-07-06'));

        // Journal entries scoped.
        $this->assertSame(1, $this->countReservationJournalRows(self::WINTER_LODGE_ID, 'reserve'));
        $this->assertSame(0, $this->countReservationJournalRows(self::SUMMER_LODGE_ID, 'reserve'));
    }

    public function test_summer_cancel_does_not_affect_winter_inventory(): void
    {
        $this->seedRoomSpec(self::WINTER_LODGE_ID, self::ROOM_TYPE, 10);
        $this->seedRoomSpec(self::SUMMER_LODGE_ID, self::ROOM_TYPE, 10);
        $this->manager->populate_room_inventory(self::WINTER_LODGE_ID, '2026-08-01', '2026-08-10');
        $this->manager->populate_room_inventory(self::SUMMER_LODGE_ID, '2026-08-01', '2026-08-10');

        $winter_jid = $this->manager->reserve(
            self::WINTER_LODGE_ID, self::ROOM_TYPE,
            '2026-08-05', '2026-08-07', 4, self::REQUESTER, 1, 'winter reserve'
        );
        $summer_jid = $this->manager->reserve(
            self::SUMMER_LODGE_ID, self::ROOM_TYPE,
            '2026-08-05', '2026-08-07', 5, self::REQUESTER, 2, 'summer reserve'
        );

        $this->assertSame(6, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-08-05'));
        $this->assertSame(5, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-08-05'));

        // Cancel SUMMER only.
        $this->manager->unreserve(self::REQUESTER, $summer_jid, 'cancel summer');

        // Summer restored.
        $this->assertSame(10, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-08-05'));

        // Winter unchanged.
        $this->assertSame(6, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-08-05'));

        // Cancel journal scoped.
        $this->assertSame(1, $this->countReservationJournalRows(self::SUMMER_LODGE_ID, 'cancel'));
        $this->assertSame(0, $this->countReservationJournalRows(self::WINTER_LODGE_ID, 'cancel'));
    }

    public function test_both_lodges_can_exhaust_capacity_independently(): void
    {
        $this->seedRoomSpec(self::WINTER_LODGE_ID, self::ROOM_TYPE, 2);
        $this->seedRoomSpec(self::SUMMER_LODGE_ID, self::ROOM_TYPE, 2);
        $this->manager->populate_room_inventory(self::WINTER_LODGE_ID, '2026-09-01', '2026-09-05');
        $this->manager->populate_room_inventory(self::SUMMER_LODGE_ID, '2026-09-01', '2026-09-05');

        // Both reserve all rooms for same dates.
        $w = $this->manager->reserve(
            self::WINTER_LODGE_ID, self::ROOM_TYPE,
            '2026-09-02', '2026-09-04', 2, self::REQUESTER, 10, 'fill winter'
        );
        $s = $this->manager->reserve(
            self::SUMMER_LODGE_ID, self::ROOM_TYPE,
            '2026-09-02', '2026-09-04', 2, self::REQUESTER, 11, 'fill summer'
        );

        $this->assertGreaterThan(0, $w, 'Winter should succeed');
        $this->assertGreaterThan(0, $s, 'Summer should succeed despite winter being full');

        $this->assertSame(0, $this->getAvailableRooms(self::WINTER_LODGE_ID, self::ROOM_TYPE, '2026-09-02'));
        $this->assertSame(0, $this->getAvailableRooms(self::SUMMER_LODGE_ID, self::ROOM_TYPE, '2026-09-02'));
    }
}
