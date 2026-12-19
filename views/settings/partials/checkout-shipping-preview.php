<?php
/**
 * Live preview of the checkout shipping selector.
 *
 * Rendered inside the Customize Checkout tab. The markup mirrors what
 * assets/js/agenwebsite-shipping.js builds at checkout, and the tab enqueues the
 * real frontend stylesheet, so the preview is the shipping list itself rather
 * than a drawing of it.
 *
 * One block is rendered per "Mode Tampilan Ongkir" value and only the selected
 * one is shown, so switching the mode above updates the preview immediately:
 *   by_speed -> speed groups   (aw-speed-*)
 *   grouped  -> courier groups (aw-courier-*)
 *   by_price -> price groups   (aw-price-*)
 *   flat     -> plain list     (no group cards)
 *
 * Colours are applied live as CSS custom properties by the script in
 * settings-customize-checkout.php.
 *
 * @package AgenWebsite Shipping
 */
if (!defined('ABSPATH')) {
    exit;
}

$preview_currency = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : 'Rp';

// Language-tab labels, so the preview reads the way the merchant's checkout does.
$lang = array(
    'header'   => $data['lang_shipping_header'] ?? 'Pilih Metode Pengiriman',
    'services' => $data['lang_service_count'] ?? 'layanan',
    'options'  => $data['lang_option_count'] ?? 'opsi',
    'cheapest' => $data['lang_cheapest'] ?? 'Termurah',
);

// Sample rates. Index order below is referenced by every mode's grouping.
$preview_rates = array(
    array('name' => 'JNE REG', 'eta' => '1-2 days', 'price' => 10000, 'display' => '10.000'),
    array('name' => 'JNE YES', 'eta' => '1 days', 'price' => 18000, 'display' => '18.000'),
    array('name' => 'REGULER', 'eta' => '1-2 days', 'price' => 8000, 'display' => '8.000'),
    array('name' => 'Gosend Instant', 'eta' => '1-3 hours', 'price' => 22575, 'display' => '22.575'),
    array('name' => 'Pos Kargo Barang', 'eta' => '14 days', 'price' => 22500, 'display' => '22.500'),
);

// Grouping per display mode, matching the classification in
// awShippingDisplay.groupByCourier / enhanceSpeedDisplay / enhancePriceDisplay.
$preview_modes = array(
    'by_speed' => array(
        'prefix' => 'speed',
        'count'  => $lang['options'],
        'mark'   => 'none',
        'groups' => array(
            array('label' => $data['lang_speed_instant'] ?? 'Instan', 'items' => array(3)),
            array('label' => $data['lang_speed_express'] ?? 'Express', 'items' => array(1)),
            array('label' => $data['lang_speed_regular'] ?? 'Regular', 'items' => array(0, 2)),
            array('label' => $data['lang_speed_kargo'] ?? 'Kargo/Trucking', 'items' => array(4)),
        ),
    ),
    'grouped' => array(
        'prefix' => 'courier',
        'count'  => $lang['services'],
        'mark'   => 'per_group',
        'groups' => array(
            array('label' => 'JNE', 'items' => array(0, 1)),
            array('label' => 'SiCepat', 'items' => array(2)),
            array('label' => 'Gosend', 'items' => array(3)),
            array('label' => 'POS', 'items' => array(4)),
        ),
    ),
    'by_price' => array(
        'prefix' => 'price',
        'count'  => $lang['options'],
        'mark'   => 'overall',
        'groups' => array(
            array('label' => $data['lang_price_cheap'] ?? 'Ekonomis (< Rp10.000)', 'items' => array(2)),
            array('label' => $data['lang_price_standard'] ?? 'Standar (Rp10.000 - Rp20.000)', 'items' => array(0, 1)),
            array('label' => $data['lang_price_priority'] ?? 'Prioritas (> Rp20.000)', 'items' => array(3, 4)),
        ),
    ),
    'flat' => array(
        'prefix' => '',
        'count'  => '',
        'mark'   => 'none',
        'groups' => array(),
    ),
);

// The mode currently stored (free licenses are forced to flat, same as checkout).
$preview_active_mode = $data['display_mode'] ?? 'by_speed';
if ($disabled_section) {
    $preview_active_mode = 'flat';
}
if (!isset($preview_modes[$preview_active_mode])) {
    $preview_active_mode = 'by_speed';
}

/**
 * One rate row, already in the shape decorateRate() produces at checkout.
 */
if (!function_exists('aw_shipping_render_preview_rate')) :
    function aw_shipping_render_preview_rate($rate, $input_name, $input_id, $selected, $cheapest, $currency, $cheapest_label)
    {
        ?>
        <li class="<?php echo $selected ? 'aw-rate-selected' : ''; ?>">
            <input type="radio" name="<?php echo esc_attr($input_name); ?>" class="shipping_method"
                   id="<?php echo esc_attr($input_id); ?>" <?php checked($selected); ?>>
            <label class="aw-svc-label" for="<?php echo esc_attr($input_id); ?>">
                <span class="aw-svc-main">
                    <span class="aw-svc-name"><?php echo esc_html($rate['name']); ?></span>
                    <span class="aw-svc-meta">
                        <span class="aw-svc-eta"><?php echo esc_html($rate['eta']); ?></span>
                        <?php if ($cheapest) : ?>
                            <span class="aw-svc-tag"><?php echo esc_html($cheapest_label); ?></span>
                        <?php endif; ?>
                    </span>
                </span>
                <span class="aw-svc-price">
                    <span class="woocommerce-Price-amount amount">
                        <bdi><span class="woocommerce-Price-currencySymbol"><?php echo esc_html($currency); ?></span><?php echo esc_html($rate['display']); ?></bdi>
                    </span>
                </span>
            </label>
        </li>
        <?php
    }
endif;
?>
<div class="aw-shipping-preview" id="aw-shipping-preview" data-active-mode="<?php echo esc_attr($preview_active_mode); ?>">
    <?php foreach ($preview_modes as $mode_key => $mode) :
        $is_active_mode = ($mode_key === $preview_active_mode);
        $input_name = 'aw_preview_rate_' . $mode_key;

        // Cheapest overall, used by by_price (matches aw-cheapest-overall).
        $cheapest_overall = 0;
        foreach ($preview_rates as $index => $rate) {
            if ($rate['price'] < $preview_rates[$cheapest_overall]['price']) {
                $cheapest_overall = $index;
            }
        }
        ?>
        <ul class="woocommerce-shipping-methods aw-enhanced aw-preview-list"
            data-preview-mode="<?php echo esc_attr($mode_key); ?>"
            <?php echo $is_active_mode ? '' : 'hidden'; ?>>
            <li class="aw-shipping-header-row">
                <div class="aw-shipping-label-header">
                    <span class="aw-shipping-title"><?php echo esc_html($lang['header']); ?></span>
                </div>
            </li>

            <?php if ($mode_key === 'flat') : ?>
                <?php foreach ($preview_rates as $index => $rate) :
                    aw_shipping_render_preview_rate(
                        $rate,
                        $input_name,
                        'aw-preview-' . $mode_key . '-' . $index,
                        $index === 0,
                        false,
                        $preview_currency,
                        $lang['cheapest']
                    );
                endforeach; ?>
            <?php else :
                $prefix = $mode['prefix'];
                foreach ($mode['groups'] as $group_index => $group) :
                    // The group holding the pre-selected rate is the one left open,
                    // exactly like the checkout script does.
                    $has_selected = in_array(0, $group['items'], true);

                    // Cheapest inside this group (grouped mode only).
                    $cheapest_in_group = $group['items'][0];
                    foreach ($group['items'] as $item_index) {
                        if ($preview_rates[$item_index]['price'] < $preview_rates[$cheapest_in_group]['price']) {
                            $cheapest_in_group = $item_index;
                        }
                    }
                    ?>
                    <div class="aw-<?php echo esc_attr($prefix); ?>-group">
                        <div class="aw-<?php echo esc_attr($prefix); ?>-group-header <?php echo $has_selected ? 'active has-selected' : ''; ?>"
                             role="button" tabindex="0" aria-expanded="<?php echo $has_selected ? 'true' : 'false'; ?>">
                            <span class="aw-<?php echo esc_attr($prefix); ?>-name"><?php echo esc_html($group['label']); ?></span>
                            <span class="aw-<?php echo esc_attr($prefix); ?>-count"><?php echo count($group['items']); ?> <?php echo esc_html($mode['count']); ?></span>
                            <span class="aw-<?php echo esc_attr($prefix); ?>-toggle" aria-hidden="true"></span>
                        </div>
                        <ul class="aw-<?php echo esc_attr($prefix); ?>-services" <?php echo $has_selected ? '' : 'style="display:none;"'; ?>>
                            <?php foreach ($group['items'] as $item_index) :
                                $is_cheapest = ($mode['mark'] === 'per_group' && $item_index === $cheapest_in_group)
                                    || ($mode['mark'] === 'overall' && $item_index === $cheapest_overall);

                                aw_shipping_render_preview_rate(
                                    $preview_rates[$item_index],
                                    $input_name,
                                    'aw-preview-' . $mode_key . '-' . $item_index,
                                    $item_index === 0,
                                    $is_cheapest,
                                    $preview_currency,
                                    $lang['cheapest']
                                );
                            endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    <?php endforeach; ?>

    <p class="aw-preview-caption">Pratinjau mengikuti <strong>Mode Tampilan Ongkir</strong> di atas dan memakai gaya yang sama dengan halaman checkout. Klik judul grup untuk buka/tutup, klik layanan untuk melihat status terpilih.</p>
</div>
