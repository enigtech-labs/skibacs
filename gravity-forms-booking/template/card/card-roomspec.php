<?php
/**
 * Template: card-roomspec.php
 * Purpose: Lodge room specification settings (winter/summer).
 */
if (!defined('ABSPATH')) exit;

$config = $this->session->get_config();
$winter_lodge_id = (int) $config['winter_booking']['lodge_id'];
$summer_lodge_id = (int) $config['summer_booking']['lodge_id'];

$inventory_manager = $this->session->get_lodge_room_inventory_manager();
$winter_specs = $inventory_manager->get_room_specifications($winter_lodge_id);
$summer_specs = $inventory_manager->get_room_specifications($summer_lodge_id);
?>

<div class="settings-card">
    <h2>Room Specifications</h2>
    <?php if (isset($_GET['edit_roomspec'])): ?>
        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data">
            <?php wp_nonce_field($this->action, $this->nounce); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />

            <?php
            // Helper to extract alias/rank from note JSON
            function slb_parse_note($note) {
                $decoded = json_decode($note, true);
                return is_array($decoded) ? $decoded : [];
            }
            ?>
            <table class="form-table" style="margin-bottom:0;">
                <!-- Winter Room Spec Header -->
                <tr>
                    <th colspan="6" style="background: #c8daef; color: #1b3358;">Winter Room Spec (Lodge <?php echo esc_html($winter_lodge_id); ?>)</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Type</th>
                    <th>Capacity</th>
                    <th># Rooms</th>
                    <th>Alias</th>
                    <th>Rank</th>
                    <th></th>
                </tr>
                <tbody id="winter-spec-body">
                <?php if (!empty($winter_specs)): ?>
                    <?php foreach ($winter_specs as $spec):
                        $note_data = slb_parse_note($spec->note);
                    ?>
                    <tr style="background: #eaf2fb;" class="spec-row">
                        <td><input type="text" name="winter_type[]" value="<?php echo esc_attr($spec->type); ?>" required readonly style="width:120px;background:#eee;cursor:not-allowed;" /></td>
                        <td><input type="number" min="1" name="winter_capacity[]" value="<?php echo esc_attr($spec->room_capacity); ?>" required style="width:70px;" /></td>
                        <td><input type="number" min="0" name="winter_number_of_rooms[]" value="<?php echo esc_attr($spec->number_of_rooms); ?>" required style="width:70px;" /></td>
                        <td><input type="text" name="winter_alias[]" value="<?php echo esc_attr($note_data['alias'] ?? ''); ?>" required style="width:120px;" /></td>
                        <td><input type="number" name="winter_rank[]" value="<?php echo esc_attr($note_data['rank'] ?? ''); ?>" required style="width:70px;" /></td>
                        <input type="hidden" name="winter_note_original[]" value="<?php echo esc_attr($spec->note); ?>" />
                        <td><button type="button" class="button remove-row-btn" title="Remove">&times;</button></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr style="background: #eaf2fb;" class="spec-row">
                        <td><input type="text" name="winter_type[]" value="" required style="width:120px;" /></td>
                        <td><input type="number" min="1" name="winter_capacity[]" value="" required style="width:70px;" /></td>
                        <td><input type="number" min="0" name="winter_number_of_rooms[]" value="" required style="width:70px;" /></td>
                        <td><input type="text" name="winter_alias[]" value="" required style="width:120px;" /></td>
                        <td><input type="number" name="winter_rank[]" value="" required style="width:70px;" /></td>
                        <input type="hidden" name="winter_note_original[]" value="{}" />
                        <td><button type="button" class="button remove-row-btn" title="Remove">&times;</button></td>
                    </tr>
                <?php endif; ?>
                </tbody>
                <tr style="background: #eaf2fb;">
                    <td colspan="6"><button type="button" class="button add-row-btn" data-season="winter">+ Add Row</button></td>
                </tr>

                <!-- Summer Room Spec Header -->
                <tr>
                    <th colspan="6" style="background: #c8daef; color: #1b3358;">Summer Room Spec (Lodge <?php echo esc_html($summer_lodge_id); ?>)</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Type</th>
                    <th>Capacity</th>
                    <th># Rooms</th>
                    <th>Alias</th>
                    <th>Rank</th>
                    <th></th>
                </tr>
                <tbody id="summer-spec-body">
                <?php if (!empty($summer_specs)): ?>
                    <?php foreach ($summer_specs as $spec):
                        $note_data = slb_parse_note($spec->note);
                    ?>
                    <tr style="background: #eaf2fb;" class="spec-row">
                        <td><input type="text" name="summer_type[]" value="<?php echo esc_attr($spec->type); ?>" required readonly style="width:120px;background:#eee;cursor:not-allowed;" /></td>
                        <td><input type="number" min="1" name="summer_capacity[]" value="<?php echo esc_attr($spec->room_capacity); ?>" required style="width:70px;" /></td>
                        <td><input type="number" min="0" name="summer_number_of_rooms[]" value="<?php echo esc_attr($spec->number_of_rooms); ?>" required style="width:70px;" /></td>
                        <td><input type="text" name="summer_alias[]" value="<?php echo esc_attr($note_data['alias'] ?? ''); ?>" required style="width:120px;" /></td>
                        <td><input type="number" name="summer_rank[]" value="<?php echo esc_attr($note_data['rank'] ?? ''); ?>" required style="width:70px;" /></td>
                        <input type="hidden" name="summer_note_original[]" value="<?php echo esc_attr($spec->note); ?>" />
                        <td><button type="button" class="button remove-row-btn" title="Remove">&times;</button></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr style="background: #eaf2fb;" class="spec-row">
                        <td><input type="text" name="summer_type[]" value="" required style="width:120px;" /></td>
                        <td><input type="number" min="1" name="summer_capacity[]" value="" required style="width:70px;" /></td>
                        <td><input type="number" min="0" name="summer_number_of_rooms[]" value="" required style="width:70px;" /></td>
                        <td><input type="text" name="summer_alias[]" value="" required style="width:120px;" /></td>
                        <td><input type="number" name="summer_rank[]" value="" required style="width:70px;" /></td>
                        <input type="hidden" name="summer_note_original[]" value="{}" />
                        <td><button type="button" class="button remove-row-btn" title="Remove">&times;</button></td>
                    </tr>
                <?php endif; ?>
                </tbody>
                <tr style="background: #eaf2fb;">
                    <td colspan="6"><button type="button" class="button add-row-btn" data-season="summer">+ Add Row</button></td>
                </tr>
            </table>
            <div class="settings-btn-row">
                <button type="submit" name="save_room_spec" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit_roomspec')); ?>" id="roomspec-cancel-btn" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <?php
        // Helper to extract alias/rank from note JSON (read-only view)
        if (!function_exists('slb_parse_note')) {
            function slb_parse_note($note) {
                $decoded = json_decode($note, true);
                return is_array($decoded) ? $decoded : [];
            }
        }
        ?>
        <table class="form-table" style="margin-bottom:0;">
            <!-- Winter Room Spec Header -->
            <tr>
                <th colspan="5" style="background: #c8daef; color: #1b3358;">Winter Room Spec (Lodge <?php echo esc_html($winter_lodge_id); ?>)</th>
            </tr>
            <tr style="background: #eaf2fb;">
                <th>Type</th>
                <th>Capacity</th>
                <th># Rooms</th>
                <th>Alias</th>
                <th>Rank</th>
            </tr>
            <?php if (!empty($winter_specs)): ?>
                <?php foreach ($winter_specs as $spec):
                    $note_data = slb_parse_note($spec->note);
                ?>
                <tr style="background: #eaf2fb;">
                    <td><?php echo esc_html($spec->type); ?></td>
                    <td><?php echo esc_html($spec->room_capacity); ?></td>
                    <td><?php echo esc_html($spec->number_of_rooms); ?></td>
                    <td><?php echo esc_html($note_data['alias'] ?? '–'); ?></td>
                    <td><?php echo esc_html($note_data['rank'] ?? '–'); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr style="background: #eaf2fb;">
                    <td colspan="5" style="color:#888; font-style:italic;">No room specifications defined.</td>
                </tr>
            <?php endif; ?>

            <!-- Summer Room Spec Header -->
            <tr>
                <th colspan="5" style="background: #d5e4ef; color: #1b3358;">Summer Room Spec (Lodge <?php echo esc_html($summer_lodge_id); ?>)</th>
            </tr>
            <tr style="background: #f3f9fd;">
                <th>Type</th>
                <th>Capacity</th>
                <th># Rooms</th>
                <th>Alias</th>
                <th>Rank</th>
            </tr>
            <?php if (!empty($summer_specs)): ?>
                <?php foreach ($summer_specs as $spec):
                    $note_data = slb_parse_note($spec->note);
                ?>
                <tr style="background: #f3f9fd;">
                    <td><?php echo esc_html($spec->type); ?></td>
                    <td><?php echo esc_html($spec->room_capacity); ?></td>
                    <td><?php echo esc_html($spec->number_of_rooms); ?></td>
                    <td><?php echo esc_html($note_data['alias'] ?? '–'); ?></td>
                    <td><?php echo esc_html($note_data['rank'] ?? '–'); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr style="background: #f3f9fd;">
                    <td colspan="5" style="color:#888; font-style:italic;">No room specifications defined.</td>
                </tr>
            <?php endif; ?>
        </table>
        <div style="position:absolute;right:30px;bottom:14px;display:flex;gap:14px;align-items:center;">
            <a href="#" class="door-edit-icon" style="position:static;" onclick="this.nextElementSibling.submit(); return false;">💾 Export</a>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:none;">
                <?php wp_nonce_field($this->action, $this->nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />
                <input type="hidden" name="export_room_spec" value="1" />
            </form>

            <a href="#" class="door-edit-icon" style="position:static;" onclick="document.getElementById('roomspec_csv_input').click(); return false;">📤 Import</a>
            <form id="roomspec-import-form" method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data" style="display:none;"
                  onsubmit="return confirm('This will replace all current room specifications with the imported CSV data. Continue?');">
                <?php wp_nonce_field($this->action, $this->nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />
                <input type="file" id="roomspec_csv_input" name="roomspec_csv" accept=".csv" required
                       onchange="this.closest('form').submit();" />
                <input type="hidden" name="import_room_spec" value="1" />
            </form>

            <?php
            require_once SLB_PLUGIN_DIR . 'include/card-setting/setting-roomspec.php';
            if (RoomSpecSetting::has_backup()):
            ?>
            <a href="#" class="door-edit-icon" style="position:static;color:#b32d2e;" onclick="if(confirm('This will revert room specifications to the state before the last import. Continue?')){this.nextElementSibling.submit();} return false;">&#8634; Revert</a>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:none;">
                <?php wp_nonce_field($this->action, $this->nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />
                <input type="hidden" name="revert_room_spec" value="1" />
            </form>
            <?php endif; ?>

            <a href="<?php echo esc_url( add_query_arg('edit_roomspec', 1, remove_query_arg(['success', 'error'])) ); ?>" class="door-edit-icon" title="Edit" style="position:static;">&#9998; Edit</a>
        </div>
    <?php endif; ?>
</div>

<script>
jQuery(document).ready(function ($) {
    function createRow(season) {
        return '<tr style="background: #eaf2fb;" class="spec-row">' +
            '<td><input type="text" name="' + season + '_type[]" value="" required style="width:120px;" /></td>' +
            '<td><input type="number" min="1" name="' + season + '_capacity[]" value="" required style="width:70px;" /></td>' +
            '<td><input type="number" min="0" name="' + season + '_number_of_rooms[]" value="" required style="width:70px;" /></td>' +
            '<td><input type="text" name="' + season + '_alias[]" value="" required style="width:120px;" /></td>' +
            '<td><input type="number" name="' + season + '_rank[]" value="" required style="width:70px;" /></td>' +
            '<input type="hidden" name="' + season + '_note_original[]" value="{}" />' +
            '<td><button type="button" class="button remove-row-btn" title="Remove">&times;</button></td>' +
            '</tr>';
    }

    $('.add-row-btn').on('click', function () {
        var season = $(this).data('season');
        $('#' + season + '-spec-body').append(createRow(season));
        slbFormDirty = true;
    });

    $(document).on('click', '.remove-row-btn', function () {
        var tbody = $(this).closest('tbody');
        if (tbody.find('.spec-row').length > 1) {
            $(this).closest('tr').remove();
            slbFormDirty = true;
        }
    });

    // Track form changes for cancel confirmation
    var slbFormDirty = false;
    var $form = $('form').has('[name="save_room_spec"]');
    var slbInitialState = $form.serialize();

    $form.on('change input', 'input, select, textarea', function () {
        slbFormDirty = ($form.serialize() !== slbInitialState);
    });

    $('#roomspec-cancel-btn').on('click', function (e) {
        if (slbFormDirty) {
            if (!confirm('You have unsaved changes. Are you sure you want to cancel?')) {
                e.preventDefault();
            }
        }
    });
});
</script>
