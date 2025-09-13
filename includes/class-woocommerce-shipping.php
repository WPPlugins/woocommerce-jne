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

        // Apply shipping subsidies (PRO feature)
        $shipping_subsidy_obj = null;
        $subsidy = null;
        $max_discount_amount = 0;
        $subsidy_name = '';
        
        if (($validation['type'] ?? '') !== 'free' && $country == 'ID' && !empty($state)) {
            $shipping_subsidy_obj = new AWShipping_Shipping_Subsidy();
            $subsidy = $shipping_subsidy_obj->get_subsidy_by_destination($state, $city, $district);
        }

        foreach ($api_cost as $line) {
            $original_price = $line['price'];
            
            // Calculate potential discount for session storage (but don't apply to rate)
            $discount_amount = 0;
            if ($subsidy && $shipping_subsidy_obj) {
                $discount_amount = $shipping_subsidy_obj->calculate_discount($subsidy, $original_price);
                
                // Track maximum discount for session storage
                if ($discount_amount > $max_discount_amount) {
                    $max_discount_amount = $discount_amount;
                    $subsidy_name = $subsidy['name'] ?? '';
                }
            }
            
            $etd = isset($line['etd']) && !empty($line['etd']) ? ' (' . $line['etd'] . ')' : '';
            $label = $line['label'] . $etd;
            
            $rate = apply_filters('woocommerce_agenwebsite_tarif', array(
                'id' => $this->id . '_' . $line['service_id'],
                'label' => $label,
                'cost' => $original_price, // Keep original price, discount will be applied as fee
                'meta_data' => array_merge($line, array(
                    'original_price' => $original_price,
                    'discount_amount' => $discount_amount,
                    'subsidy_applied' => $discount_amount > 0 ? $subsidy['name'] : null
                ))
            ));

            $this->add_rate($rate);
        }
        
        // Store shipping subsidy info in session for separate display
        if (WC()->session) {
            if ($max_discount_amount > 0) {
                WC()->session->set('aw_shipping_subsidy_discount', $max_discount_amount);
                WC()->session->set('aw_shipping_subsidy_name', $subsidy_name);
            } else {
                WC()->session->__unset('aw_shipping_subsidy_discount');
                WC()->session->__unset('aw_shipping_subsidy_name');
            }
        }

        return true;
    }

}
