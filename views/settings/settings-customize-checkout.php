<?php
/**
 * Customize Checkout Settings View
 *
 * One form, one Save Changes button for the whole tab: the field-simplification
 * toggles (all tiers) and the PRO display/colour options post together. PRO rows
 * stay disabled on a free license and carry a hidden input with the stored value,
 * so a free merchant saving this tab never wipes the paid settings.
 *
 * @package AgenWebsite Shipping
 * @since 2.2.5
 */
if (!defined('ABSPATH')) {
    exit;
}

$validation = aw_shipping_validate_get_license();
$type_license = $validation['type'] ?? '';
$disabled_section = aw_shipping_is_tab_restricted('customize_checkout');
$data = aw_shipping_options();
?>

<?php if ($disabled_section) : ?>
    <div class="aw-upgrade-banner">
        <div class="aw-upgrade-content">
            <div class="aw-upgrade-icon">
                <span class="dashicons dashicons-star-filled"></span>
            </div>
            <div class="aw-upgrade-text">
                <h3>🎨 Kustomisasi Tampilan Checkout - Eksklusif PRO</h3>
                <p>Anda menggunakan <strong>Versi Gratis</strong>. Upgrade ke <strong>PRO</strong> untuk mengkustomisasi tampilan checkout sesuai kebutuhan toko Anda!</p>
                <div class="aw-premium-features">
                    <span class="feature-item">🗺️ Filter Provinsi</span>
                    <span class="feature-item">🏙️ Popup Kota Modern</span>
                    <span class="feature-item">📦 Mode Tampilan Ongkir</span>
                    <span class="feature-item">🎨 Warna Metode Pengiriman</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=customize-checkout" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <?php if (function_exists('aw_shipping_pro_trial_cta')) { aw_shipping_pro_trial_cta('customize-checkout'); } ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
// -------------------------------------------------------------------------
// Simple Checkout section (available to ALL license tiers).
// -------------------------------------------------------------------------
$simple_fields = [
    'force_legacy_checkout' => [
        'title'       => 'Paksa Checkout Klasik (Legacy)',
        'label'       => 'Gunakan halaman Checkout & Cart versi klasik (shortcode).',
        'description' => 'Otomatis mengubah halaman Checkout dan Cart dari WooCommerce Blocks ke versi klasik (shortcode) saat disimpan. Diperlukan agar penyederhanaan field di bawah ini berfungsi.',
    ],
    'hide_billing_last_name' => [
        'title'       => 'Sembunyikan Nama Belakang',
        'label'       => 'Hapus field <strong>Last Name / Nama Belakang</strong> dari checkout.',
        'description' => '',
    ],
    'hide_billing_company' => [
        'title'       => 'Sembunyikan Perusahaan',
        'label'       => 'Hapus field <strong>Company / Perusahaan</strong> dari checkout.',
        'description' => '',
    ],
    'hide_billing_address_2' => [
        'title'       => 'Sembunyikan Alamat 2',
        'label'       => 'Hapus field <strong>Address 2 / Alamat baris 2</strong> dari checkout.',
        'description' => '',
    ],
    'hide_billing_email' => [
        'title'       => 'Sembunyikan Email',
        'label'       => 'Hapus field <strong>Email Address</strong> dari checkout.',
        'description' => 'Perhatian: menghapus Email berarti pelanggan tidak menerima email konfirmasi pesanan. Nonaktif secara default.',
    ],
    'hide_order_comments' => [
        'title'       => 'Sembunyikan Catatan Pesanan',
        'label'       => 'Hapus field <strong>Additional information / Order notes (Catatan pesanan)</strong> dari checkout.',
        'description' => '',
    ],
];

$palette_defaults = aw_shipping_checkout_color_defaults();
?>

<form action="" method="POST" class="aw-customize-checkout-form">
    <table class="form-table">
        <tbody>
        <tr>
            <th class="for-title settings-section-title" scope="row" colspan="3">
                <div class="section-title-wrapper">
                    <h3>
                        <span class="dashicons dashicons-editor-removeformatting"></span>
                        Sederhanakan Field Checkout
                    </h3>
                    <p class="section-description">Hapus field yang tidak diperlukan agar checkout lebih cepat dan sederhana. Tersedia untuk semua tipe lisensi.</p>
                </div>
            </th>
        </tr>
        <?php foreach ($simple_fields as $key => $field) :
            $value = aw_shipping_checkout_field_value($key);
            ?>
            <tr class="wrap-<?php echo esc_attr($key); ?>">
                <th scope="row">
                    <label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($field['title']); ?></label>
                </th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="no">
                    <input name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]"
                           type="checkbox"
                           id="<?php echo esc_attr($key); ?>"
                           value="yes" <?php checked($value, 'yes', true); ?>>
                    <?php if (!empty($field['label'])) : ?>
                        <label for="<?php echo esc_attr($key); ?>">
                            <span class="description"><?php echo wp_kses_post($field['label']); ?></span>
                        </label>
                    <?php endif; ?>
                    <?php if (!empty($field['description'])) : ?>
                        <p class="description"><?php echo wp_kses_post($field['description']); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <table class="form-table <?php echo $disabled_section ? 'aw-locked-settings' : ''; ?>">
        <tbody>
        <?php
        foreach ($options as $key => $line) :
            $value = (isset($data[$key]) ? $data[$key] : (isset($line['default']) ? $line['default'] : ''));
            $is_locked = $disabled_section && isset($line['pro_only']) && $line['pro_only'];

            // For free users, force default values
            if ($disabled_section && isset($line['pro_only']) && $line['pro_only']) {
                $value = $line['default'] ?? '';
                // Force flat mode for free users
                if ($key === 'display_mode') {
                    $value = 'flat';
                }
            }
            ?>
            <tr class="wrap-<?php echo esc_attr($key); ?> <?php echo $is_locked ? 'aw-setting-locked' : ''; ?>">
                <?php if ($line['type'] == 'title') : ?>
                    <th class="for-title settings-section-title" scope="row" colspan="3">
                        <div class="section-title-wrapper">
                            <h3 for="agenwebsite_shipping[<?php echo esc_attr($key); ?>]">
                                <span class="dashicons dashicons-admin-customizer"></span>
                                <?php echo esc_html($line['title']); ?>
                            </h3>
                            <?php if (!empty($line['description'])) : ?>
                                <p class="section-description"><?php echo esc_html($line['description']); ?></p>
                            <?php endif; ?>
                        </div>
                    </th>
                <?php else : ?>
                    <th scope="row">
                        <label for="agenwebsite_shipping[<?php echo esc_attr($key); ?>]">
                            <?php echo esc_html($line['title']); ?>
                            <?php if ($is_locked) : ?>
                                <span class="aw-pro-lock-icon" title="Fitur PRO">
                                    <span class="dashicons dashicons-lock"></span>
                                </span>
                            <?php endif; ?>
                        </label>
                    </th>
                    <td colspan="2">
                        <?php if ($line['type'] == 'select') : ?>
                            <select <?php echo $is_locked ? 'disabled' : ''; ?>
                                    class="auto-confirm-select"
                                    name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]"
                                    id="<?php echo esc_attr($key); ?>"
                                    style="min-width: 300px;">
                                <?php foreach ($line['options'] as $opt_key => $option) : ?>
                                    <option value="<?php echo esc_attr($opt_key); ?>" <?php selected($value, $opt_key); ?>>
                                        <?php echo esc_html($option); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($is_locked) : ?>
                                <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>">
                            <?php endif; ?>
                        <?php elseif ($line['type'] == 'checkbox') : ?>
                            <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="no">
                            <input <?php echo $is_locked ? 'disabled' : ''; ?>
                                   name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]"
                                   type="checkbox"
                                   id="<?php echo esc_attr($key); ?>"
                                   value="yes" <?php checked($value, 'yes', true); ?>>
                            <?php if (!empty($line['label'])) : ?>
                                <label for="<?php echo esc_attr($key); ?>">
                                    <span class="description"><?php echo esc_html($line['label']); ?></span>
                                </label>
                            <?php endif; ?>
                            <?php if ($is_locked) : ?>
                                <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>">
                            <?php endif; ?>
                        <?php elseif ($line['type'] == 'color') :
                            $value = aw_shipping_sanitize_hex($value, $line['default'] ?? '#000000');
                            ?>
                            <span class="aw-checkout-color-field">
                                <input type="color"
                                       id="<?php echo esc_attr($key); ?>_swatch"
                                       class="aw-checkout-color-swatch"
                                       value="<?php echo esc_attr($value); ?>"
                                       autocomplete="off"
                                    <?php echo $is_locked ? 'disabled' : ''; ?>>
                                <input type="text"
                                       name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]"
                                       id="<?php echo esc_attr($key); ?>"
                                       class="aw-checkout-color-hex"
                                       data-token="<?php echo esc_attr($key); ?>"
                                       value="<?php echo esc_attr($value); ?>"
                                       placeholder="<?php echo esc_attr($line['default'] ?? '#000000'); ?>"
                                       maxlength="7" spellcheck="false" autocomplete="off"
                                    <?php echo $is_locked ? 'disabled' : ''; ?>>
                                <?php if (!$is_locked) : ?>
                                    <button type="button" class="button-link aw-checkout-color-reset"
                                            data-default="<?php echo esc_attr($line['default'] ?? '#000000'); ?>">Reset</button>
                                <?php endif; ?>
                            </span>
                            <?php if ($is_locked) : ?>
                                <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>">
                            <?php endif; ?>
                        <?php elseif ($line['type'] == 'checkout_preview') : ?>
                            <?php include aw_shipping_plugin_path() . '/views/settings/partials/checkout-shipping-preview.php'; ?>
                        <?php endif; ?>

                        <?php if (!empty($line['description'])) : ?>
                            <p class="description"><?php echo wp_kses_post($line['description']); ?></p>
                        <?php endif; ?>

                        <?php if ($is_locked) : ?>
                            <p class="aw-pro-notice">
                                <span class="dashicons dashicons-star-filled"></span>
                                Upgrade ke PRO untuk mengubah pengaturan ini
                            </p>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <input type="hidden" name="page" value="agenwebsite_shipping">
    <input type="hidden" name="action" value="save">
    <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
    <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>"/>
    <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
</form>

<style>
    .aw-checkout-color-field {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .aw-checkout-color-field .aw-checkout-color-swatch {
        width: 44px;
        height: 32px;
        padding: 2px;
        border: 1px solid #ccd0d4;
        border-radius: 6px;
        background: #fff;
        cursor: pointer;
    }

    .aw-checkout-color-field .aw-checkout-color-hex {
        width: 104px;
        font-family: Consolas, Monaco, monospace;
        text-transform: lowercase;
    }

    .aw-checkout-color-field .aw-checkout-color-reset {
        color: #646970;
        text-decoration: none;
    }

    .aw-checkout-color-field .aw-checkout-color-reset:hover {
        color: #015c80;
    }

    .aw-shipping-preview {
        max-width: 460px;
        padding: 20px;
        background: #f6f7f7;
        border: 1px solid #dcdcde;
        border-radius: 10px;
    }

    .aw-shipping-preview .aw-preview-caption {
        margin: 12px 0 0;
        font-size: 12px;
        line-height: 1.6;
        color: #646970;
    }

    /* Only the list matching the selected Mode Tampilan Ongkir is shown. */
    .aw-shipping-preview .aw-preview-list[hidden] {
        display: none !important;
    }
</style>
<script>
    jQuery(function ($) {
        var $preview = $('#aw-shipping-preview');
        var $previewLists = $preview.find('.aw-preview-list');

        function toRgb(hex) {
            hex = String(hex).replace('#', '');
            if (hex.length === 3) {
                hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
            }
            return [parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16)];
        }

        function toHex(rgb) {
            return '#' + rgb.map(function (v) {
                return ('0' + Math.round(v).toString(16)).slice(-2);
            }).join('');
        }

        // Same derivations as aw_shipping_checkout_palette() in PHP, so the
        // preview matches what gets saved.
        function mix(color, base, weight) {
            var w = Math.max(0, Math.min(100, weight)) / 100;
            var a = toRgb(color), b = toRgb(base);
            return toHex([0, 1, 2].map(function (i) {
                return a[i] * w + b[i] * (1 - w);
            }));
        }

        function shade(hex, percent) {
            return percent < 0 ? mix(hex, '#000000', 100 + percent) : mix(hex, '#ffffff', 100 - percent);
        }

        function rgba(hex, alpha) {
            var c = toRgb(hex);
            return 'rgba(' + c[0] + ', ' + c[1] + ', ' + c[2] + ', ' + alpha + ')';
        }

        function readableOn(hex) {
            var lum = toRgb(hex).map(function (v) {
                v = v / 255;
                return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
            });
            return (0.2126 * lum[0] + 0.7152 * lum[1] + 0.0722 * lum[2]) > 0.45 ? '#101a22' : '#ffffff';
        }

        function readColor(id, fallback) {
            var value = ($('#' + id).val() || '').trim();
            if (/^#?[0-9a-fA-F]{3}$/.test(value) || /^#?[0-9a-fA-F]{6}$/.test(value)) {
                var hex = value.charAt(0) === '#' ? value : '#' + value;
                return hex.length === 4 ? mix(hex, hex, 100) : hex.toLowerCase();
            }
            return fallback;
        }

        // The checkout renders whichever grouping "Mode Tampilan Ongkir" selects,
        // so the preview shows that same block: speed / courier / price / flat.
        function syncPreviewMode() {
            if (!$previewLists.length) return;

            var mode = $('#display_mode').val() || $preview.data('active-mode') || 'by_speed';
            var $target = $previewLists.filter('[data-preview-mode="' + mode + '"]');

            if (!$target.length) {
                $target = $previewLists.filter('[data-preview-mode="flat"]');
            }

            $previewLists.attr('hidden', 'hidden');
            $target.removeAttr('hidden');
        }

        function renderPreview() {
            if (!$previewLists.length) return;

            var accent = readColor('checkout_accent_color', '<?php echo esc_js($palette_defaults['checkout_accent_color']); ?>');
            var text = readColor('checkout_text_color', '<?php echo esc_js($palette_defaults['checkout_text_color']); ?>');
            var surface = readColor('checkout_surface_color', '<?php echo esc_js($palette_defaults['checkout_surface_color']); ?>');
            var border = readColor('checkout_border_color', '<?php echo esc_js($palette_defaults['checkout_border_color']); ?>');
            var corners = {rounded: ['14px', '10px'], soft: ['8px', '6px'], square: ['0px', '0px']};
            var radius = corners[$('#checkout_corner_style').val()] || corners.rounded;

            var tokens = {
                '--aw-ship-accent': accent,
                '--aw-ship-accent-strong': shade(accent, -14),
                '--aw-ship-accent-soft': mix(accent, surface, 7),
                '--aw-ship-accent-tint': mix(accent, surface, 16),
                '--aw-ship-accent-ring': rgba(accent, 0.2),
                '--aw-ship-accent-contrast': readableOn(accent),
                '--aw-ship-text': text,
                '--aw-ship-muted': mix(text, surface, 58),
                '--aw-ship-surface': surface,
                '--aw-ship-surface-alt': mix(border, surface, 45),
                '--aw-ship-surface-sunken': mix(border, surface, 22),
                '--aw-ship-border': border,
                '--aw-ship-border-strong': mix(text, border, 24),
                '--aw-ship-radius': radius[0],
                '--aw-ship-radius-sm': radius[1]
            };

            // Set on each list: an inline property on the element itself beats the
            // stylesheet defaults declared on .woocommerce-shipping-methods.
            $previewLists.each(function () {
                var node = this;
                Object.keys(tokens).forEach(function (token) {
                    node.style.setProperty(token, tokens[token]);
                });
            });
        }

        // Swatch <-> hex field, both drive the preview.
        $(document).on('input change', '.aw-checkout-color-swatch', function () {
            $(this).closest('.aw-checkout-color-field').find('.aw-checkout-color-hex').val(this.value);
            renderPreview();
        });

        $(document).on('input', '.aw-checkout-color-hex', function () {
            var value = this.value.trim();
            if (/^#?[0-9a-fA-F]{6}$/.test(value)) {
                $(this).closest('.aw-checkout-color-field')
                    .find('.aw-checkout-color-swatch')
                    .val(value.charAt(0) === '#' ? value : '#' + value);
            }
            renderPreview();
        });

        // Normalize "f70" / "FF7F00" to "#ff7f00" when the field loses focus.
        $(document).on('blur change', '.aw-checkout-color-hex', function () {
            var value = this.value.trim().replace(/^#/, '');
            if (/^[0-9a-fA-F]{3}$/.test(value)) {
                value = value[0] + value[0] + value[1] + value[1] + value[2] + value[2];
            }
            if (/^[0-9a-fA-F]{6}$/.test(value)) {
                this.value = ('#' + value).toLowerCase();
                $(this).closest('.aw-checkout-color-field').find('.aw-checkout-color-swatch').val(this.value);
            }
            renderPreview();
        });

        $(document).on('click', '.aw-checkout-color-reset', function () {
            var $field = $(this).closest('.aw-checkout-color-field');
            var fallback = $(this).data('default');
            $field.find('.aw-checkout-color-hex').val(fallback);
            $field.find('.aw-checkout-color-swatch').val(fallback);
            renderPreview();
        });

        $(document).on('change', '#checkout_corner_style', renderPreview);

        // admin.js may force the select back to "flat" on a free license, so react
        // to the value settling rather than to the click alone.
        $(document).on('change', '#display_mode', function () {
            syncPreviewMode();
            setTimeout(syncPreviewMode, 600);
        });

        // Preview groups expand/collapse the same way the checkout does.
        $preview.on('click keydown', '.aw-courier-group-header, .aw-speed-group-header, .aw-price-group-header', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            var $header = $(this);
            var expanded = !$header.hasClass('active');
            $header.toggleClass('active', expanded).attr('aria-expanded', expanded ? 'true' : 'false');
            $header.next('ul').slideToggle(180);
        });

        $preview.on('change', 'input[type="radio"]', function () {
            var $list = $(this).closest('.aw-preview-list');
            var $group = $(this).closest('.aw-courier-group, .aw-speed-group, .aw-price-group');

            $list.find('li').removeClass('aw-rate-selected');
            $(this).closest('li').addClass('aw-rate-selected');

            $list.find('.aw-courier-group-header, .aw-speed-group-header, .aw-price-group-header').removeClass('has-selected');
            $group.children('div').first().addClass('has-selected');
        });

        syncPreviewMode();
        renderPreview();
    });
</script>
