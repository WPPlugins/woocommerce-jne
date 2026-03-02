<?php
/**
 * Customize Checkout Settings View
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
                    <span class="feature-item">⚖️ Tampilan Berat</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=customize-checkout" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <p class="aw-upgrade-note">Free trial 14 hari</p>
            </div>
        </div>
    </div>
<?php endif; ?>

<form action="" method="POST">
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

    <?php
    if (!$disabled_section) : ?>
        <input type="hidden" name="page" value="agenwebsite_shipping">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="tab" value="<?php echo $tab; ?>"/>
        <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
    <?php endif; ?>
</form>
