<?php
/**
 * AgenWebsite Shipping API
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Api')):

    class AWShipping_Api
    {

        /* @var array */
        private $data;

        /**
         * Constructor
         *
         * @return void
         * @since 1.0.0
         */
        public function __construct()
        {
            $this->product = 'agenwebsite-shipping';
            $this->product_version = defined('AW_SHIPPING_VERSION') ? AW_SHIPPING_VERSION : '1.0.0';
            $this->license_code = aw_shipping_license();
            $this->url = AW_SHIPPING_API_URL;
            $this->timeout = apply_filters('woocommerce_agenwebsite_api_timeout', 300);
            
            // Get version information
            $this->wordpress_version = get_bloginfo('version');
            $this->woocommerce_version = defined('WC_VERSION') ? WC_VERSION : 'N/A';
            $this->php_version = phpversion();
            $this->site_url = get_site_url();
        }

        /**
         * Magic Setter
         *
         * @return void
         * @since 1.0.0
         */
        public function __set($name, $value)
        {
            $this->data[$name] = $value;
        }

        /**
         * Magic Getter
         *
         * @return mixed
         * @since 1.0.0
         */
        public function __get($name)
        {
            if (array_key_exists($name, $this->data)) {
                return $this->data[$name];
            }

            return false;
        }

        /**
         * Get URL of API AgenWebsite
         *
         * @access public
         * @param string $method
         * @param array $param
         * @return string $uri
         * @since 1.0.0
         */
        public function get_uri($method, $param = array())
        {

            $uri = $this->url;
            $this->method = $method;

            switch ($method) {
                case 'license':
                    $uri .= '/license/activate';
                    break;
                case 'search_data':
                    $uri .= '/shipping/data';
                    break;
                case 'price':
                    $uri .= '/shipping/price';
                    break;
                case 'price-international':
                    $uri .= '/shipping/price-international';
                    break;
                case 'tracking':
                    $uri .= '/shipping/tracking';
                    break;
                case 'services':
                    $uri .= '/shipping/services';
                    break;
                case 'couriers':
                    $uri .= '/shipping/couriers';
                    break;
                case 'cross_sell_products':
                    $uri .= '/cross-sell/products';
                    break;
                case 'bundle_offer':
                    $uri .= '/bundle-offer/current';
                    break;
                case 'bundle_offer_event':
                    $uri .= '/bundle-offer/event';
                    break;
                case 'trial_fallback':
                    $uri .= '/trial/fallback';
                    break;
                case 'trial_start':
                    $uri .= '/trial/start';
                    break;
            }

            $uri .= $this->build_param($param);

            return $uri;
        }

        /**
         * Build param API from array
         *
         * @access private
         * @param array $param
         * @return string $param
         * @since 1.0.0
         */
        private function build_param($args = array())
        {
            $param = '';

            $i = 0;
            foreach ($args as $name => $value) {
                $param .= ($i == 0) ? '?' : '';
                $param .= $name . '=' . rawurlencode($value);
                $param .= (++$i == count($args)) ? '' : '&';
            }

            return $param;
        }

        /**
         * Check license empty or not
         *
         * @access public
         * @return bool
         * @since 1.0.0
         */
        public function check_license()
        {
            if ($this->license_code == '') {
                $result['status'] = 'error';
                $result['message'] = __('Kode Lisensi belum diisi.', 'agenwebsite-shipping');
                $result['result'] = '';

                $this->result = $result;

                return false;
            }

            return true;
        }

        /**
         * Remote get
         *
         * @access public
         * @return array $result
         * @since 1.0.0
         */
        public function remote_get($method, $param = array(), $force = false)
        {
            $original_param = $param;

            if ($this->check_license() || $force) {

                $param_uri = $this->build_param($param);

                $param['license'] = $this->license_code;
                $param['product'] = $this->product;
                $param['currency'] = get_woocommerce_currency();
                $param['converter'] = 'google';

                $headers['browser'] = sprintf('%s; %s', $this->browser['name'], $this->browser['version']);
                $headers['platform'] = $this->browser['platform'];
                $headers['app'] = sprintf('%ss; %s', $this->product, $this->product_version);
                $headers['param-uri'] = $param_uri;

                // Add version tracking headers
                $headers['plugin-version'] = $this->product_version;
                $headers['wordpress-version'] = $this->wordpress_version;
                $headers['woocommerce-version'] = $this->woocommerce_version;
                $headers['php-version'] = $this->php_version;
                $headers['site-url'] = $this->site_url;

                $this->response = wp_remote_get($this->get_uri($method, $param), array('timeout' => $this->timeout, 'headers' => $headers));

                $this->process_result();

                if ($this->maybe_use_fallback_license($method, $param['license'])) {
                    return $this->remote_get($method, $original_param, $force);
                }

            }

            return $this->result;

        }

        /**
         * Remote put
         *
         * @access public
         * @return array $result
         * @since 1.0.0
         */
        public function remote_post($method, $param = array(), $additional = array())
        {
            $body['license'] = $this->license_code;
            $body['product'] = $this->product;
            $body = array_merge($body, $additional);
            
            // Add version tracking headers for POST requests
            $headers = array(
                'plugin-version' => $this->product_version,
                'wordpress-version' => $this->wordpress_version,
                'woocommerce-version' => $this->woocommerce_version,
                'php-version' => $this->php_version,
                'site-url' => $this->site_url
            );

            $this->response = wp_remote_post($this->get_uri($method, $param), array('timeout' => $this->timeout, 'body' => $body, 'headers' => $headers));

            $this->process_result();

            $used_license = isset($body['license']) ? (string) $body['license'] : '';
            $fallback_license = $this->maybe_use_fallback_license($method, $used_license);
            if ($fallback_license) {
                if (isset($additional['license']) && $additional['license'] === $used_license) {
                    $additional['license'] = $fallback_license;
                }
                return $this->remote_post($method, $param, $additional);
            }

            return $this->result;
        }

        /**
         * The installed key was rejected as expired or unknown: switch to the saved Free/Lite
         * key (see AWShipping_License_Fallback) and let the caller retry once, so checkout
         * rates keep working when a trial key runs out.
         *
         * Activation calls are excluded: there a rejected key is the one being validated.
         *
         * @param string $method
         * @param string $used_license Key sent with the failed request.
         * @return string|false The key to retry with, or false.
         */
        private function maybe_use_fallback_license($method, $used_license)
        {
            if (!class_exists('AWShipping_License_Fallback')) {
                return false;
            }
            if (is_array($this->result) && $this->result['status'] === 'success') {
                // api-core accepted the key, so a "dead key" flag for it is stale (renewed).
                // /trial/* answer 200 for an expired key as well, so they prove nothing.
                if (strpos((string) $method, 'trial') !== 0) {
                    AWShipping_License_Fallback::note_key_alive((string) $used_license);
                }
                return false;
            }
            if ($method === 'license' || $this->fallback_retried) {
                return false;
            }
            if (!is_array($this->result) || $this->result['status'] !== 'error') {
                return false;
            }

            $fallback_license = AWShipping_License_Fallback::maybe_revert_from_response(
                (string) $used_license,
                isset($this->result['code']) ? $this->result['code'] : 0,
                isset($this->result['message']) ? $this->result['message'] : ''
            );
            if (!$fallback_license) {
                return false;
            }

            $this->fallback_retried = true;
            $this->license_code = $fallback_license;
            return $fallback_license;
        }

        /**
         * Process result
         *
         * @access public
         * @return void
         * @since 1.0.0
         */
        public function process_result()
        {
            $cant_connect = false;

            if (!is_wp_error($this->response)) {
                $body = json_decode($this->response['body'], TRUE);

                $code = wp_remote_retrieve_response_code($this->response);
                if ($code == 200) {
                    $result['status'] = 'success';
                    $result['message'] = $body['message'];
                    $result['result'] = $body['data'];
                } else {
                    $result['status'] = 'error';
                    $result['message'] = $body['message'] ?? 'Gagal terhubung dengan AgenWebsite';
                    $result['result'] = '';
                    // Machine-readable refusal code, e.g. /trial/start's 409 { reason }.
                    if (is_array($body) && isset($body['reason']) && is_string($body['reason'])) {
                        $result['reason'] = $body['reason'];
                    }
                }
                // HTTP status, so callers can tell an expired key (401) from an outage.
                $result['code'] = (int) $code;

            } else {

                $cant_connect = true;

            }

            if ($cant_connect) {
                $result['status'] = 'error';
                $result['message'] = __('Gagal terhubung dengan AgenWebsite', 'agenwebsite-shipping');
                $result['result'] = '';
                $result['code'] = 0;
            }

            $this->result = $result;

        }
    }

endif;
