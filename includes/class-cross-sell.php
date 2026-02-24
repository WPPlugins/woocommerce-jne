<?php
/**
 * AgenWebsite Shipping Cross-Sell
 *
 * Displays cross-sell cards for other AgenWebsite plugins on the settings page.
 *
 * @package AgenWebsite Shipping
 * @since 2.4.0
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_CrossSell')) :

    class AWShipping_CrossSell
    {
        private $transient_key = 'aw_shipping_cross_sell_products';
        private $transient_expiry = DAY_IN_SECONDS;
        private $plugin_slug = 'agenwebsite-shipping';

        private static $plugin_file_map = array(
            'agenwebsite-shipping' => 'agenwebsite-shipping/agenwebsite-shipping.php',
            'agenwebsite-payment' => 'agenwebsite-payments/agenwebsite-payments.php',
            'agenwebsite-storekit' => 'agenwebsite-storekit/agenwebsite-storekit.php',
            'agenwebsite-whatsapp-notification' => 'agenwebsite-whatsapp-notification/agenwebsite-whatsapp-notification.php',
            'agenwebsite-multi-currency' => 'agenwebsite-multi-currency/agenwebsite-multi-currency.php',
        );

        private static $plugin_settings_map = array(
            'agenwebsite-payment' => 'admin.php?page=agenwebsite_payments',
            'agenwebsite-storekit' => 'admin.php?page=agenwebsite-storekit',
            'agenwebsite-whatsapp-notification' => 'admin.php?page=agenwebsite-whatsapp-notification',
            'agenwebsite-multi-currency' => 'admin.php?page=agenwebsite_multi_currency',
        );

        public function get_products()
        {
            $cached = get_transient($this->transient_key);
            if ($cached !== false) {
                return $this->filter_installed($cached);
            }

            $api = new AWShipping_Api();
            $result = $api->remote_post('cross_sell_products');

            if ($result['status'] === 'success' && !empty($result['result'])) {
                $products = $result['result'];
                set_transient($this->transient_key, $products, $this->transient_expiry);
                return $this->filter_installed($products);
            }

            return array();
        }

        private function filter_installed($products)
        {
            if (!function_exists('is_plugin_active')) {
                include_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (!function_exists('get_plugins')) {
                include_once ABSPATH . 'wp-admin/includes/plugin.php';
            }

            $installed_plugins = get_plugins();

            return array_values(array_filter(array_map(function ($product) use ($installed_plugins) {
                $slug = $product['slug'];
                $plugin_file = isset(self::$plugin_file_map[$slug]) ? self::$plugin_file_map[$slug] : null;

                if ($plugin_file && isset($installed_plugins[$plugin_file])) {
                    if (is_plugin_active($plugin_file)) {
                        $product['_status'] = 'active';
                    } else {
                        $product['_status'] = 'inactive';
                    }
                } else {
                    $product['_status'] = 'not_installed';
                }

                // Skip current plugin (shipping) if active
                if ($slug === $this->plugin_slug && $product['_status'] === 'active') {
                    return null;
                }

                return $product;
            }, $products)));
        }

        public function render()
        {
            $products = $this->get_products();
            if (empty($products)) {
                ?>
                <div class="aw-cross-sell-section">
                    <div class="aw-cross-sell-empty">
                        <span class="dashicons dashicons-plugins-checked" style="font-size: 48px; width: 48px; height: 48px; color: #ddd;"></span>
                        <h3>Tidak ada plugin tambahan tersedia</h3>
                        <p>Semua plugin AgenWebsite sudah terpasang atau data belum tersedia. Silakan coba lagi nanti.</p>
                    </div>
                </div>
                <?php
                return;
            }
            ?>
            <div class="aw-cross-sell-section">
                <div class="aw-cross-sell-header">
                    <h2>Lengkapi Toko Online Anda</h2>
                    <p>Plugin AgenWebsite lainnya untuk meningkatkan performa toko Anda</p>
                </div>
                <div class="aw-cross-sell-grid">
                    <?php foreach ($products as $product) : ?>
                        <div class="aw-cross-sell-card">
                            <?php if (!empty($product['image'])) : ?>
                                <div class="aw-cross-sell-image">
                                    <img src="<?php echo esc_url($product['image']); ?>" alt="<?php echo esc_attr($product['name']); ?>" />
                                </div>
                            <?php endif; ?>
                            <div class="aw-cross-sell-card-top">
                                <div class="aw-cross-sell-icon" style="background: <?php echo esc_attr($product['iconColor']); ?>15; color: <?php echo esc_attr($product['iconColor']); ?>">
                                    <i class="<?php echo esc_attr(strpos($product['icon'], 'fab') !== false ? $product['icon'] : 'fas ' . $product['icon']); ?>"></i>
                                </div>
                                <div class="aw-cross-sell-title-wrap">
                                    <h3><?php echo esc_html($product['name']); ?></h3>
                                    <span class="aw-cross-sell-tagline"><?php echo esc_html($product['tagline']); ?></span>
                                </div>
                            </div>
                            <p class="aw-cross-sell-desc"><?php echo esc_html($product['description']); ?></p>
                            <ul class="aw-cross-sell-features">
                                <?php foreach ($product['features'] as $feature) : ?>
                                    <li><span class="aw-cross-sell-check">&#10003;</span> <?php echo esc_html($feature); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="aw-cross-sell-footer">
                                <?php if ($product['_status'] === 'active' && isset(self::$plugin_settings_map[$product['slug']])) : ?>
                                    <span class="aw-cross-sell-status aw-cross-sell-status--active">&#10003; Aktif</span>
                                    <a href="<?php echo esc_url(admin_url(self::$plugin_settings_map[$product['slug']])); ?>"
                                       class="aw-button aw-button-secondary">
                                        Pengaturan &rarr;
                                    </a>
                                <?php elseif ($product['_status'] === 'inactive' && isset(self::$plugin_file_map[$product['slug']])) : ?>
                                    <span class="aw-cross-sell-status aw-cross-sell-status--inactive">&#9679; Non-aktif</span>
                                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . urlencode(self::$plugin_file_map[$product['slug']])), 'activate-plugin_' . self::$plugin_file_map[$product['slug']])); ?>"
                                       class="aw-button aw-button-primary">
                                        Aktifkan
                                    </a>
                                <?php else : ?>
                                    <span class="aw-cross-sell-price"><?php echo esc_html($product['price']); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($product['_status'] === 'active') : ?>
                                <a href="<?php echo esc_url($product['ctaLink'] . '?utm_source=plugin&utm_medium=cross-sell&utm_campaign=' . $this->plugin_slug); ?>"
                                   class="aw-cross-sell-btn-full" target="_blank" rel="noopener">
                                    Lihat Detail Plugin
                                </a>
                            <?php elseif ($product['_status'] === 'not_installed') : ?>
                                <a href="<?php echo esc_url($product['ctaLink'] . '?utm_source=plugin&utm_medium=cross-sell&utm_campaign=' . $this->plugin_slug); ?>"
                                   class="aw-cross-sell-btn-full aw-cross-sell-btn-full--primary" target="_blank" rel="noopener">
                                    <?php echo esc_html($product['ctaText']); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
        }
    }

endif;
