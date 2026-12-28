<?php
defined('ABSPATH') or exit;

return [
    'reservation_detail' => [
        'class'         => ReservationDetailReport::class,
        'title'         => 'Reservation Detail',
        'button_title'  => 'Reservation Detail',
        'file'          => 'reservation-detail.php',
        'slug'          => 'reservation_detail',
        'empty_message' => 'No reservations found.',
    ],
    'lodge_manager_report' => [
        'class'         => LodgeManagerReport::class,
        'title'         => 'Lodge Manager Report',
        'button_title'  => 'Lodge Manager',
        'file'          => 'lodge-manager.php',
        'slug'          => 'lodge_manager',
        'empty_message' => 'No reservation data found.',
    ],
    'forest_service_report' => [
        'class'         => ForestServiceReport::class,
        'title'         => 'Forest Service Report',
        'button_title'  => 'Forest Service',
        'file'          => 'forest-service.php',
        'slug'          => 'forest_service',
        'empty_message' => 'No data found.',
    ],
    'room_inventory_summary' => [
        'class'         => RoomInventorySummaryReport::class,
        'title'         => 'Room Inventory Summary',
        'button_title'  => 'Inventory Summary',
        'file'          => 'room-inventory-summary.php',
        'slug'          => 'room_inventory_summary',
        'empty_message' => 'No inventory data found.',
    ],
    'view_log' => [
        'class'         => ViewLogReport::class,
        'title'         => 'Activity Log',
        'button_title'  => 'Log',
        'file'          => 'view-log.php',
        'slug'          => 'view_log',
        'empty_message' => 'No log data found.',
    ],
    'parking_lot' => [
        'class'         => ParkingLotReport::class,
        'title'         => 'Parking Lot Report',
        'button_title'  => 'Parking Lot',
        'file'          => 'parking-lot.php',
        'slug'          => 'parking_lot',
        'empty_message' => 'No parking records found.',
    ],
];
