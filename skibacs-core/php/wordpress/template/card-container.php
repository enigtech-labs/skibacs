<?php
/**
 * Template: card-container.php
 * Purpose: Render card navigation and content dynamically
 *
 * Variables provided by CardAbstract:
 *   @var array  $cards
 *   @var string $active_tab
 *   @var string $admin_slug
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="card-container">
    <!-- ==============================
         TAB NAVIGATION
         ============================== -->
    <div class="card-tabs">
        <?php foreach ($cards as $card): ?>
            <?php
            if (!empty($card['hidden'])) continue;
            if (isset($card['capability']) && !current_user_can($card['capability'])) continue;

            $is_active = ($active_tab === $card['id']) ? ' active' : '';
            $icon_html = !empty($card['icon'])
                ? '<span class="dashicons ' . esc_attr($card['icon']) . '"></span> '
                : '';
            $tooltip = !empty($card['desc'])
                ? ' title="' . esc_attr($card['desc']) . '"'
                : '';
            ?>
            <a href="?page=<?php echo esc_attr($admin_slug); ?>&tab=<?php echo esc_attr($card['id']); ?>"
               class="card-tab<?php echo esc_attr($is_active); ?>"<?php echo $tooltip; ?>>
               <?php echo $icon_html . esc_html($card['title']); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- ==============================
         CARD CONTENT
         ============================== -->
    <div class="card-content">
        <?php
        $matched = false;
        foreach ($cards as $card) {
            if ($card['id'] === $active_tab) {
                $matched = true;
                $template = $card_template_root . $card['template'];

                if (file_exists($template)) {
                    include $template;
                } else {
                    printf(
                        '<div style="padding:40px;text-align:center;color:#888;">Template not found: %s</div>',
                        esc_html($card['template'])
                    );
                }
                break;
            }
        }

        if (!$matched) {
            echo '<div style="padding:40px;text-align:center;color:#888;">Card not available.</div>';
        }
        ?>
    </div>
</div>
