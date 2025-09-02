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

        $country = WC()->customer->get_shipping_country();
        $state = WC()->customer->get_shipping_state();
        $city = WC()->customer->get_shipping_city();
        $zipcode = WC()->customer->get_shipping_postcode();

        $customer_id = WC()->session->get_customer_id();
        $customer_lat = WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id) ?? "";

        $explode_field_city = explode(', ', $city);
        $city = $explode_field_city[0] ?? '';
        $district = $explode_field_city[1] ?? '';

        $enabler = $options['enable'] ?? 'yes';
        $couriers = [];
        if ($enabler == 'yes') {
            $couriers = $options['courier'] ?? [];
        }

        $instant_enable = $options['instant_enable'] ?? 'no';
        if ($instant_enable == 'yes') {
            $couriers = array_merge($couriers, $options['courier_instant'] ?? []);
        }
        $couriers = array_unique($couriers);

        $total_weight = aw_shipping_calculate_weight($package['contents']);

        $method = $is_blocks_checkout ? 'zipcode' : '';

        $api_cost = [];
        
        // Check for custom tariffs first (PRO feature)
        $validation = aw_shipping_validate_get_license();
        if (($validation['type'] ?? '') !== 'free' && $country == 'ID' && !empty($state)) {
            $custom_tariff_obj = new AWShipping_Custom_Tariff();
            $custom_tariff = $custom_tariff_obj->get_tariff_by_destination($state, $city);
            
            if ($custom_tariff) {
                // Use custom tariff rates
                $custom_rates = $custom_tariff_obj->calculate_shipping_cost($custom_tariff, $total_weight);
                $api_cost = array_merge($api_cost, $custom_rates);
            }
        }
        
        if ($country == 'ID' && (( !empty($city) && !empty($district) ) || !empty($zipcode))) {
            $api_cost_domestic = aw_shipping_get_costs($state, $city, $district, $zipcode, $total_weight, $couriers, $customer_lat, $method);
            if (!empty($api_cost_domestic)) {
                $api_cost = array_merge($api_cost, $api_cost_domestic);
            }
        }

        if (($options['international_enable'] ?? 'no') == 'yes' && $country != 'ID') {
            $couriers_international = $options['courier_international'] ?? [];
            $api_cost_international = aw_shipping_get_costs_international($country, $total_weight, $couriers_international);

            if (!empty($api_cost_international)) {
                $api_cost = array_merge($api_cost, $api_cost_international);
            }
        }

        if (empty($api_cost)) return false;

        foreach ($api_cost as $line) {
            $etd = isset($line['etd']) && !empty($line['etd']) ? ' (' . $line['etd'] . ')' : '';
            $rate = apply_filters('woocommerce_agenwebsite_tarif', array(
                'id' => $this->id . '_' . $line['service_id'],
                'label' => $line['label'] . $etd,
                'cost' => $line['price'],
                'meta_data' => $line
            ));

            $this->add_rate($rate);
        }

        return true;
    }

}
