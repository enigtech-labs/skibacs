<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<table id="report-table" class="widefat striped" border="1" cellpadding="6" cellspacing="0">
    <thead><tr>
        <?php foreach ($headers as $header) : ?>
            <th scope="col"><?php echo esc_html((string) $header); ?></th>
        <?php endforeach; ?>
    </tr></thead>
    <tbody>
        <?php if (!$rows) : ?>
            <tr><td colspan="<?php echo esc_attr((string) max(1, count($headers))); ?>"><?php echo esc_html($empty_message); ?></td></tr>
        <?php else : ?>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <?php foreach ($headers as $header) : ?>
                        <?php $value = $this->format_delivery_value($row[$header] ?? ''); ?>
                        <td>
                            <?php if (!$email && strtolower((string) $header) === 'extra' && $value !== '') : ?>
                                <details><summary><?php echo esc_html__('View Extra', 'default'); ?></summary><pre class="core-report-extra"><?php echo esc_html($value); ?></pre></details>
                            <?php else : ?>
                                <?php echo esc_html($value); ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
