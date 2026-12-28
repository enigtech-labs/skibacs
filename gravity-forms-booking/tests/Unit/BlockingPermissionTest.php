<?php

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Mockery;

/** Only administrators may block rooms, wherever the request comes from. */
class BlockingPermissionTest extends TestCase
{
    private const FORM_ID = 11;

    private $inventory;
    private bool $isAdmin = false;
    private bool $isLoggedIn = false;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\stubs([
            'rgpost'            => function ($key) { return $_POST[$key] ?? ''; },
            'rgar'              => function ($arr, $key) { return $arr[$key] ?? ''; },
            'is_admin'          => function () { return false; },
            'is_wp_error'       => function ($v) { return $v instanceof \WP_Error; },
            'current_user_can'  => function ($capability) { return $capability === 'administrator' && $this->isAdmin; },
            'is_user_logged_in' => function () { return $this->isLoggedIn; },
            'get_permalink'     => function () { return 'https://example.com/blocking/'; },
            'wp_login_url'      => function ($to) { return 'https://example.com/login?to=' . $to; },
            'esc_html'          => function ($v) { return $v; },
            'esc_url'           => function ($v) { return $v; },
        ]);
        $this->inventory = Mockery::mock();
        // A request at an address that is not the blocking page.
        $_SERVER['REQUEST_URI'] = '/another-page/';
        $_POST = ['input_1' => '99', 'input_3' => '123456', 'input_4' => '2027-01-05', 'input_8' => '2027-01-07'];
    }

    protected function tearDown(): void
    {
        $_POST = [];
        unset($_SERVER['REQUEST_URI']);
        \GFAPI::reset();
        parent::tearDown();
    }

    private function make(): \GravityBlocking
    {
        $session = Mockery::mock();
        $session->config = ['blocking' => ['form_id' => self::FORM_ID, 'finger_print' => 'lodge-blocking']];
        $session->shouldReceive('get_lodge_room_inventory_manager')->andReturn($this->inventory);
        return new \GravityBlocking($session);
    }

    private function form(): array
    {
        return ['id' => self::FORM_ID, 'fields' => array_map(static fn($id) => (object) [
            'id' => $id, 'type' => 'text', 'label' => '', 'failed_validation' => false, 'validation_message' => '',
        ], [1, 3, 4, 8, 9, 27])];
    }

    /** @dataProvider users */
    public function test_others_do_not_see_the_form(bool $loggedIn): void
    {
        $this->isLoggedIn = $loggedIn;
        $html = $this->make()->handle_form_html('<form></form>');
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('Only administrators', $html);
        $this->assertSame(!$loggedIn, str_contains($html, 'login?to=https://example.com/blocking/'));
    }

    public function users(): array
    {
        return ['visitor' => [false], 'user without the role' => [true]];
    }

    public function test_administrator_sees_the_form(): void
    {
        $this->isAdmin = true;
        $this->assertSame('<form></form>', $this->make()->handle_form_html('<form></form>'));
    }

    public function test_checks_are_registered_at_any_address(): void
    {
        $blocking = $this->make();
        $this->assertNotFalse(has_filter('gform_get_form_filter_' . self::FORM_ID, [$blocking, 'handle_form_html']));
        $blocking->handle_pre_process($this->form());
        $this->assertNotFalse(has_filter('gform_validation_' . self::FORM_ID, [$blocking, 'handle_validation']));
    }

    /** @dataProvider users */
    public function test_submission_of_others_is_refused(bool $loggedIn): void
    {
        $this->isLoggedIn = $loggedIn;
        $this->inventory->shouldNotReceive('get_blockable_rooms');
        $result = $this->make()->handle_validation(['is_valid' => true, 'form' => $this->form()]);
        $this->assertFalse($result['is_valid']);
    }

    public function test_submission_of_administrator_is_accepted(): void
    {
        $this->isAdmin = true;
        \GFAPI::$next_form = $this->form();
        $this->inventory->shouldReceive('get_blockable_rooms')->once()->andReturn([]);
        $result = $this->make()->handle_validation(['is_valid' => true, 'form' => $this->form()]);
        $this->assertTrue($result['is_valid']);
    }

    public function test_edit_by_others_does_not_change_blocked_rooms(): void
    {
        $this->inventory->shouldNotReceive('unblock_rooms');
        $this->inventory->shouldNotReceive('block_room');
        $this->make()->handle_post_update($this->form(), 7, []);
    }

    public function test_edit_by_administrator_changes_blocked_rooms(): void
    {
        $this->isAdmin = true;
        \GFAPI::$next_form = $this->form();
        \GFAPI::$next_entry = ['id' => 7, 'form_id' => self::FORM_ID, '1' => '99', '3' => '123456', '4' => '2027-01-05', '8' => '2027-01-07'];
        $this->inventory->shouldReceive('unblock_rooms')->once()->with('123456');
        $this->inventory->shouldReceive('populate_room_inventory')->once();
        $this->inventory->shouldReceive('recalculate_available_rooms')->once();
        $this->make()->handle_post_update($this->form(), 7, []);
    }
}
