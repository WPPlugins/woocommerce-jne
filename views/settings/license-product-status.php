<?php
/**
 * Admin View: Section - AgenWebsite Product Status
 *
 * Rendered into the #wc_agenwebsite_status box via AJAX (compact, div-based layout).
 */

if (!defined('ABSPATH')) {
    exit;
}

if ($data['success']) {
    $icon = 'good.png';
} else {
    $icon = 'bad.png';
}
?>

<!-- Status message -->
<div class="aw-status-message">
    <img src="<?php echo aw_shipping_plugin_url() . '/assets/images/' . $icon; ?>" alt="status">
    <span><b><?php echo $data['message']; ?></b></span>
</div>

<?php if ($data['success']) : ?>
    <div class="aw-status-list">
        <?php
        foreach ($data['result'] as $title => $value) {

            // replace dash to space
            $value = ($title == 'basis_kota') ? str_replace('-', ' ', $value) : $value;

            // replace underscore to space
            $title = str_replace('_', ' ', $title);

            // not print value array
            $no_print = array('code', 'message');

            // default label + value state
            $label = ucfirst($title);
            $class = 'yes';

            // convert format
            if ($title == 'expire date') {
                // relabel to Indonesian "valid until"
                $label = 'Berlaku s/d';

                // flag expired (due date already passed) before formatting for display
                $expired = strtotime($value) < current_time('timestamp');

                $value = aw_shipping_convert_date($value, 'd M Y');

                // expired license → show in red
                if ($expired) {
                    $class = 'no';
                }
            }

            // loop value from api
            if (!in_array($title, $no_print)) {
                if ($title == 'response time') {
                    if ($value > intval(1000)) {
                        $class = 'no';
                    }

                    $value = $value . 'ms';
                }
                echo '<div class="aw-status-row">';
                echo '<span class="aw-status-label">' . $label . '</span>';
                echo '<span class="aw-status-value"><mark class="' . $class . '">' . ucfirst($value) . '</mark></span>';
                echo '</div>';
            }
        }
        ?>
    </div>
<?php endif; ?>
