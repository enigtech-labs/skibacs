<?php
/**
 * Report Viewer Template
 * @var array $data
 * @var string $title
 * @var string $backlink
 * @var string $report_key
 * @var string $empty_message
 *
 */

if (!defined('ABSPATH')) {
    exit;
}

// Collect all headers from all rows for consistency
$headers = [];
foreach ($data as $row) {
    $headers = array_merge($headers, array_keys((array)$row));
}
$headers = array_values(array_unique($headers)); // deduplicate, preserve order

?>

<div class="report-container">
    <div class="table-actions">
        <a href="<?php echo esc_url($backlink); ?>">&larr; Back</a>
        <p id="report-title" class="subtitle"><?php echo $title; ?></p>
        <div class="buttons">
            <button type="button" onclick="exportTableToCSV('report-table', '<?php echo esc_attr($export_filename); ?>')"
                class="button-secondary" title="Export this report as CSV">💾 Export</button>
            <button onclick="printTable()" class="button-secondary" title="Print this report">🖨️ Print</button>
            <button onclick="reloadPage()" class="button-secondary" title="Refresh this report">🔄 Refresh</button>
            <button onclick="emailTable('report-table')" class="button-secondary" style="display:none"
                title="Email this report to me">📧 Email</button>
        </div>
    </div>

    <div class="table-container">
        <table id="report-table">
            <thead>
                <tr>
                    <?php foreach ($headers as $header): ?>
                        <th><?php echo esc_html($header); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($data)): ?>
                    <?php foreach ($data as $item): ?>
                        <tr>
                            <?php foreach ($headers as $header): ?>
                                <?php $value = $item->$header ?? ''; ?>
                                <?php if (strtolower($header) === 'extra'): ?>
                                    <td>
                                        <a href="#"
                                           onclick="showFormattedJson(<?php echo htmlspecialchars(json_encode($value), ENT_QUOTES, 'UTF-8'); ?>); return false;">
                                           View Extra
                                        </a>
                                    </td>
                                <?php else: ?>
                                    <td><?php echo esc_html($value); ?></td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?php echo max(1, count($headers)); ?>"
                            style="text-align:center; font-style:italic; color:#666;">
                            <?php echo esc_html($empty_message); ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
