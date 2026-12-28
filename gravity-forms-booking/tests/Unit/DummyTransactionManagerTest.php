<?php

namespace Tests\Unit;

/**
 * Unit tests for LBDummyTransactionManager.
 *
 * The dummy manager is a no-op stand-in used in read-only code paths.
 * These tests ensure the API is intact and that methods are callable.
 */
class DummyTransactionManagerTest extends TestCase
{
    public function test_all_methods_are_callable_without_error(): void
    {
        $mgr = new \LBDummyTransactionManager();

        // None of these should throw or return a meaningful value
        $mgr->beginTransaction();
        $mgr->commit();
        $mgr->rollback();

        // If we get here, the no-op contract is satisfied
        $this->assertTrue(true);
    }

    public function test_multiple_begin_commit_cycles(): void
    {
        $mgr = new \LBDummyTransactionManager();

        $mgr->beginTransaction();
        $mgr->commit();
        $mgr->beginTransaction();
        $mgr->rollback();

        $this->assertTrue(true);
    }
}
