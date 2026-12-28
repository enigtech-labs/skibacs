<?php

use PHPUnit\Framework\TestCase;

final class FormUpdateBoundaryTest extends TestCase
{
    public function test_production_boundary_has_no_cleanup_or_second_read(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/include/cli-form-update.php'
        );

        $this->assertSame(1, substr_count($source, 'GFAPI::get_form('));
        $this->assertSame(1, substr_count($source, 'GFAPI::update_form('));
        $this->assertStringNotContainsString('unlink(', $source);
        $this->assertStringNotContainsString('remove_owned', $source);
        $this->assertStringNotContainsString('ftruncate(', $source);
        $this->assertStringNotContainsString('rollback', strtolower($source));
        $this->assertStringNotContainsString('retry', strtolower($source));
        $this->assertStringNotContainsString('update_option(', $source);
        $this->assertStringNotContainsString('delete_option(', $source);
        $this->assertStringNotContainsString('add_entry(', $source);
        $this->assertStringNotContainsString('update_entry(', $source);
        $this->assertStringNotContainsString('delete_entry(', $source);
        $this->assertSame(1, substr_count($source, "['create_exclusive']"));
        $this->assertSame(1, substr_count($source, "['write_all']"));
        $this->assertSame(1, substr_count($source, "['flush_close']"));
        $this->assertSame(1, substr_count($source, "['read_back']"));
    }

    public function test_form_id_files_are_byte_identical(): void
    {
        $root = dirname(__DIR__, 2);

        $this->assertSame(
            '14ef37df1230e3ad3e09c81d8fb4dd3ee28a924f72f053671bdd285ed33e5afe',
            hash_file('sha256', $root . '/include/cls-my-session.php')
        );
        $this->assertSame(
            'fcd59dc0e430ea26dd49fe4c2e12517afe7106ecb241eb05c926b4a152a31f68',
            hash_file('sha256', $root . '/include/cli-form-id.php')
        );
    }

    public function test_source_has_no_remote_or_secret_surface(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/include/cli-form-update.php'
        );

        $this->assertStringNotContainsString('http://', $source);
        $this->assertStringNotContainsString('https://', $source);
        $this->assertStringNotContainsString('STDIN', $source);
        $this->assertStringNotContainsString('password', strtolower($source));
        $this->assertStringNotContainsString('credential', strtolower($source));
    }
}
