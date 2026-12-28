<?php

namespace Tests\Unit;

use Mockery;

/**
 * Tests for LBTransactionManager — the plugin's nested-transaction wrapper
 * around $wpdb.
 *
 * Every booking reservation and cancellation goes through this class, so
 * verifying its nesting and abort-propagation logic matters a great deal for
 * catching regressions in atomicity.
 *
 * Strategy
 * --------
 * LBTransactionManager grabs the global $wpdb in its constructor, so we
 * inject a Mockery mock via $GLOBALS['wpdb'] before instantiation.
 * Brain Monkey's tearDown() calls Mockery::close(), which verifies that
 * every ->once() / ->times() expectation was satisfied.
 *
 * Each test leaves the transaction manager at level 0 (fully closed) so
 * the destructor has nothing to do and cannot interfere with assertions.
 *
 * @see include/cls-common.php
 */
class TransactionManagerTest extends TestCase
{
    protected function tearDown(): void
    {
        // Remove the mock from the global so it cannot bleed into other tests.
        unset($GLOBALS['wpdb']);
        parent::tearDown(); // Brain\Monkey\tearDown() → Mockery::close()
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** Create a mock $wpdb and register it as the global. */
    private function mockWpdb(): object
    {
        $wpdb = Mockery::mock('wpdb');
        $GLOBALS['wpdb'] = $wpdb;
        return $wpdb;
    }

    // ------------------------------------------------------------------
    // Single-level transactions
    // ------------------------------------------------------------------

    public function test_begin_issues_start_transaction(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $wpdb->shouldReceive('query')->once()->with('COMMIT');

        $txn = new \LBTransactionManager();
        $txn->beginTransaction();
        $txn->commit(); // level → 0; destructor is a no-op
    }

    public function test_commit_issues_commit_sql(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $wpdb->shouldReceive('query')->once()->with('COMMIT');

        $txn = new \LBTransactionManager();
        $txn->beginTransaction();
        $txn->commit();
    }

    public function test_rollback_issues_rollback_sql(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $wpdb->shouldReceive('query')->once()->with('ROLLBACK');

        $txn = new \LBTransactionManager();
        $txn->beginTransaction();
        $txn->rollback();
    }

    // ------------------------------------------------------------------
    // Nested transactions — the core invariant for atomic booking
    // ------------------------------------------------------------------

    /**
     * Two nested beginTransaction() calls must only issue one START TRANSACTION
     * to the database. The inner begin is a logical savepoint, not a real one.
     */
    public function test_nested_begin_issues_only_one_start_transaction(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        $wpdb->shouldReceive('query')->once()->with('COMMIT');

        $txn = new \LBTransactionManager();
        $txn->beginTransaction(); // level 0→1: issues START TRANSACTION
        $txn->beginTransaction(); // level 1→2: no DB call
        $txn->commit();           // level 2→1: no DB call
        $txn->commit();           // level 1→0: issues COMMIT
    }

    /**
     * If any inner scope calls rollback(), the outer commit() must still
     * issue ROLLBACK rather than COMMIT.  This protects booking integrity:
     * a failed room reservation inside a nested scope aborts the whole booking.
     */
    public function test_inner_rollback_causes_outer_commit_to_rollback(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->once()->with('START TRANSACTION');
        // Must receive ROLLBACK, NOT COMMIT, despite the outer scope committing.
        $wpdb->shouldReceive('query')->once()->with('ROLLBACK');

        $txn = new \LBTransactionManager();
        $txn->beginTransaction(); // level 0→1
        $txn->beginTransaction(); // level 1→2
        $txn->rollback();         // level 2→1; abort++; no DB call yet
        $txn->commit();           // level 1→0; abort > 0 → issues ROLLBACK
    }

    // ------------------------------------------------------------------
    // Guard: commit / rollback without a transaction
    // ------------------------------------------------------------------

    public function test_commit_without_begin_throws(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->never(); // no DB calls expected

        $txn = new \LBTransactionManager();

        $this->expectException(\Exception::class);
        $txn->commit();
    }

    public function test_rollback_without_begin_throws(): void
    {
        $wpdb = $this->mockWpdb();
        $wpdb->shouldReceive('query')->never();

        $txn = new \LBTransactionManager();

        $this->expectException(\Exception::class);
        $txn->rollback();
    }
}
