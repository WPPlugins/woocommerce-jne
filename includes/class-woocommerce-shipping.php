<?php
/**
 * AgenWebsite Shipping - WooCommerce Frontend
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

class AWShipping_Main extends WC_Shipping_Method
{
    /**
     * Constructor
     *
     * @access public
     * @return void
     * @since 1.0.0
     **/
    public function __construct()
    {
        parent::__construct();

        $this->id = 'agenwebsite_shipping';
        $this->method_title = __('AgenWebsite Shipping', 'agenwebsite-shipping');
        $this->method_description = __('Plugin AgenWebsite Shipping mengintegrasikan ongkos kirim dengan total belanja pelanggan Anda.', 'agenwebsite-shipping');

        $this->init();
    }

    /**
     * Init function.
     */
    public function init()
    {

    }

    public function calculate_shipping($package = array())
    {
        // Detect if request comes from WooCommerce Blocks (Store API)
        $is_blocks_checkout = false;
        if (
            (defined('REST_REQUEST') && REST_REQUEST && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/wc/store/') !== false) ||
            (isset($_SERVER['HTTP_X_WC_STORE_API_NONCE']))
        ) {
            $is_blocks_checkout = true;
        }

        $options = aw_shipping_options();
        $enabler = $options['enable'] ?? 'yes';
        if ($enabler == 'no') {
            return false;
        }

        $country = WC()->customer->get_shipping_country();
        $state = WC()->customer->get_shipping_state();
        $city = WC()->customer->get_shipping_city();
        $zipcode = WC()->customer->get_shipping_postcode();

        $customer_id = WC()->session->get_customer_id();
        $customer_lat = WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id) ?? "";

        if ($country != 'ID') return false;

        $explode_field_city = explode(', ', $city);
        if (count($explode_field_city) < 2) return false;

        $city = $explode_field_city[0];
        $district = $explode_field_city[1];

        $couriers = $options['courier'] ?? [];
        $couriers = array_unique($couriers);

        $total_weight = aw_shipping_calculate_weight($package['contents']);
        $method = $is_blocks_checkout ? 'zipcode' : '';
        $api_cost = aw_shipping_get_costs($state, $city, $district, $zipcode, $total_weight, $couriers, $customer_lat, $method);

        $totalamount = floatval(preg_replace('#[^\d]#', '', WC()->cart->get_cart_total()));

        if (empty($api_cost)) return false;

        if (sizeof($package) == 0) return false;

        foreach ($api_cost as $line) {
            $rate = apply_filters('woocommerce_agenwebsite_tarif', array(
                'id' => $this->id . '_' . $line['service_id'],
                'label' => $line['label'] . ' (' . $line['etd'] . ')',
                'cost' => $line['price'],
                'meta_data' => $line
            ));

            $this->add_rate($rate);
        }

        return true;
    }

}
