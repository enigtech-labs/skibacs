<?php
/**
 * Template: card-inventory.php
 * Purpose: Lodge room inventory management.
 */
if (!defined('ABSPATH')) exit;

$config = $this->session->get_config();
$winter_form_id = (int) $config['winter_booking']['form_id'];
$summer_form_id = (int) $config['summer_booking']['form_id'];
$default_start = date('Y-m-01');
$default_end = date('Y-m-t');
?>

<div class="settings-card">
    <h2>Lodge Booking Management</h2>
    <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data">
        <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />
        <?php wp_nonce_field($this->action, $this->nounce); ?>
        <table class="form-table">
            <tr>
                <th>Lodge ID</th>
                <td>
                    <label style="display:inline-flex;align-items:center;gap:4px;margin-right:16px;">
                        <input type="radio" name="lodge_id" value="99" checked /> Winter Lodge
                    </label>
                    <label style="display:inline-flex;align-items:center;gap:4px;">
                        <input type="radio" name="lodge_id" value="100" /> Summer Lodge
                    </label>
                </td>
            </tr>
            <tr>
                <th>Start Date</th>
                <td><input type="date" id="start_date" name="start_date" required value="<?php echo esc_attr($default_start); ?>" /></td>
            </tr>
            <tr>
                <th>End Date</th>
                <td><input type="date" id="end_date" name="end_date" required value="<?php echo esc_attr($default_end); ?>" /></td>
            </tr>
        </table>
        <div class="settings-btn-row">
            <button type="submit" name="populate_inventory" class="button button-primary settings-btn-small">Populate Room Inventory</button>
        </div>
    </form>
</div>

<!-- <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script> -->
<script>
jQuery(document).ready(function ($) {
    const startDateInput = $("#start_date");
    const endDateInput = $("#end_date");

    startDateInput.on("change", function () {
        const startDate = new Date($(this).val());
        const endDate = new Date(endDateInput.val());

        // Update end_date if it is earlier than start_date
        if (endDate < startDate || !endDateInput.val()) {
            endDateInput.val($(this).val());
        }
    });
});
</script>