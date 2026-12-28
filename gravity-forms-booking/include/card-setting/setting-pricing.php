<?php
// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\lodge\core\CardSettingAbstract;

/**
 * PricingSetting
 * Handles saving winter/summer lodge pricing.
 */
class PricingSetting extends CardSettingAbstract
{
    use PricingStructure;

    protected function save_pricing(array $form_data): string
    {
        if (
            !isset($form_data['winter_member_adult'], $form_data['winter_member_child'],
                $form_data['winter_non_member_adult'], $form_data['winter_non_member_child'],
                $form_data['summer_member_adult'], $form_data['summer_member_child'],
                $form_data['summer_non_member_adult'], $form_data['summer_non_member_child'])
        ) {
            throw new \Exception('Invalid pricing data submitted.');
        }

        $new_pricing = [
            'winter_booking' => [
                'member' => [
                    'adult' => (int)$form_data['winter_member_adult'],
                    'child' => (int)$form_data['winter_member_child'],
                ],
                'non_member' => [
                    'adult' => (int)$form_data['winter_non_member_adult'],
                    'child' => (int)$form_data['winter_non_member_child'],
                ],
            ],
            'summer_booking' => [
                'member' => [
                    'adult' => (int)$form_data['summer_member_adult'],
                    'child' => (int)$form_data['summer_member_child'],
                ],
                'non_member' => [
                    'adult' => (int)$form_data['summer_non_member_adult'],
                    'child' => (int)$form_data['summer_non_member_child'],
                ],
            ],
        ];
        self::set_pricing($new_pricing);

        // Log the change
        $lodge_id = $this->session->get_config()['winter_booking']['lodge_id'];
        $inventory_manager = $this->session->get_lodge_room_inventory_manager();
        $inventory_manager->log_into_journal([
            'lodge_id' => $lodge_id,
            'action' => 'set_prices',
            'extra' => [
                'winter_member_adult' => $new_pricing['winter_booking']['member']['adult'],
                'winter_member_child' => $new_pricing['winter_booking']['member']['child'],
                'winter_non_member_adult' => $new_pricing['winter_booking']['non_member']['adult'],
                'winter_non_member_child' => $new_pricing['winter_booking']['non_member']['child'],
            ]
        ]);

        $lodge_id = $this->session->get_config()['summer_booking']['lodge_id'];
        $inventory_manager->log_into_journal([
            'lodge_id' => $lodge_id,
            'action' => 'set_prices',
            'extra' => [
                'summer_member_adult' => $new_pricing['summer_booking']['member']['adult'],
                'summer_member_child' => $new_pricing['summer_booking']['member']['child'],
                'summer_non_member_adult' => $new_pricing['summer_booking']['non_member']['adult'],
                'summer_non_member_child' => $new_pricing['summer_booking']['non_member']['child']
            ]
        ]);

        return 'Lodge pricing has been updated successfully.';
    }
}
