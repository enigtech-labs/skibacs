<?php

namespace Tests\Integration;

/**
 * Base class for Layer 3 (WordPress database integration) tests.
 *
 * Why TRUNCATE instead of relying on WP_UnitTestCase's transaction rollback:
 * Our plugin methods issue their own START TRANSACTION / COMMIT pairs via
 * LBTransactionManager. In MySQL, issuing START TRANSACTION implicitly commits
 * any already-open transaction, which breaks WP_UnitTestCase's outer wrapper.
 * The only reliable way to clean our plugin tables between tests is to TRUNCATE
 * them explicitly. TRUNCATE is a DDL statement and commits immediately — which
 * is exactly what we want for a clean slate before each test.
 */
abstract class TestCase extends \WP_UnitTestCase
{
    protected \LodgeRoomInventoryManager $manager;

    public function setUp(): void
    {
        parent::setUp();

        $this->manager = new \LodgeRoomInventoryManager();
        $this->manager->check_and_create_tables();

        global $wpdb;
        foreach ($this->pluginTables() as $table) {
            $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}{$table}");
        }
    }

    /** Plugin-owned tables that must be wiped before each test. */
    protected function pluginTables(): array
    {
        return [
            'lrim_room_specifications',
            'lrim_room_inventory',
            'lrim_journal',
            'lrim_reservation_journal',
        ];
    }

    // ── Fixture helpers ───────────────────────────────────────────────────────

    protected function seedRoomSpec(
        int $lodge_id,
        string $type,
        int $number_of_rooms,
        int $capacity = 4
    ): void {
        global $wpdb;
        $wpdb->insert("{$wpdb->prefix}lrim_room_specifications", [
            'lodge_id'        => $lodge_id,
            'type'            => $type,
            'room_capacity'   => $capacity,
            'number_of_rooms' => $number_of_rooms,
            'note'            => '',
        ]);
    }

    /**
     * Seed a single inventory row directly.
     * Use this when you need different per-date availability that cannot be
     * expressed through populate_room_inventory (which sets all dates uniformly
     * from room specs).
     */
    protected function seedInventoryRow(
        int $lodge_id,
        string $type,
        string $date,
        int $available_rooms,
        int $total_rooms = 10
    ): void {
        global $wpdb;
        $wpdb->insert("{$wpdb->prefix}lrim_room_inventory", [
            'lodge_id'        => $lodge_id,
            'type'            => $type,
            'room_capacity'   => 4,
            'number_of_rooms' => $total_rooms,
            'available_rooms' => $available_rooms,
            'date'            => $date,
        ]);
    }

    // ── Assertion helpers ─────────────────────────────────────────────────────

    protected function getAvailableRooms(int $lodge_id, string $type, string $date): ?int
    {
        global $wpdb;
        $val = $wpdb->get_var($wpdb->prepare(
            "SELECT available_rooms FROM {$wpdb->prefix}lrim_room_inventory
             WHERE lodge_id = %d AND type = %s AND date = %s",
            $lodge_id, $type, $date
        ));
        return $val !== null ? (int) $val : null;
    }

    protected function countReservationJournalRows(int $lodge_id, string $action): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lrim_reservation_journal
             WHERE lodge_id = %d AND action = %s",
            $lodge_id, $action
        ));
    }

    protected function countGeneralJournalRows(int $lodge_id, string $action): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lrim_journal
             WHERE lodge_id = %d AND action = %s",
            $lodge_id, $action
        ));
    }

    protected function getGeneralJournalRow(int $lodge_id, string $action): ?object
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lrim_journal
             WHERE lodge_id = %d AND action = %s",
            $lodge_id, $action
        ));
    }
}
