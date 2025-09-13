<?php
/**
 * AgenWebsite Shipping - Zone-based Shipping Method
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */
if (!defined('ABSPATH')) {
    exit;
}

class AWShipping_Zone_Method extends WC_Shipping_Method
{
    /**
     * Constructor
     *
     * @access public
     * @param int $instance_id
     * @return void
     * @since 2.2.0
     */
    public function __construct($instance_id = 0)
    {
        $this->id = 'agenwebsite_shipping_zone';
        $this->instance_id = absint($instance_id);
        $this->method_title = __('AgenWebsite Shipping', 'agenwebsite-shipping');
        $this->method_description = __('Plugin AgenWebsite Shipping dengan dukungan zone untuk mengintegrasikan ongkos kirim.', 'agenwebsite-shipping');
        
        // Support for zones and instance settings
        $this->supports = array(
            'shipping-zones',
            'instance-settings',
            'instance-settings-modal',
        );

        $this->init();
    }

    /**
     * Init function.
     */
    public function init()
    {
        // Load the settings
        $this->init_form_fields();
        $this->init_settings();

        // Define user set variables
        $this->title = $this->get_option('title', $this->method_title);
        $this->enabled = $this->get_option('enabled', 'yes');

        // Actions
        add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
    }

    /**
     * Define settings fields for this shipping method
     * 
     * @return void
     */
    public function init_form_fields()
    {
        $this->instance_form_fields = array(
            'advanced_section' => array(
                'title' => __('', 'agenwebsite-shipping'),
                'type' => 'title',
                'description' => __('Semua konfigurasi bisa dilakukan di menu <a href="'.admin_url('admin.php?page=agenwebsite_shipping').'">AgenWebsite Shipping</a>.', 'agenwebsite-shipping'),
            )
        );
    }
    
    /**
     * Check if the shipping method is available
     *
     * @param array $package
     * @return bool
     */
    public function is_available($package)
    {
        return $this->is_enabled();
    }

    /**
     * Calculate shipping costs
     * 
     * @param array $package
     * @return void
     */
    public function calculate_shipping($package = array())
    {
        // Placeholder for shipping calculation
        // This will be implemented based on zone settings
        // For now, just show that the method is available
        
        $rate = array(
            'id' => $this->get_rate_id(),
            'label' => $this->title,
            'cost' => 0,
            'meta_data' => array(
                'zone_method' => true,
                'instance_id' => $this->instance_id,
            ),
        );
        
        // Add a placeholder rate to show the method is working
        // In production, this would calculate actual shipping costs
        // based on the zone configuration and API calls
        
        // $this->add_rate($rate);
        
        // Note: Actual shipping calculation logic would go here
        // This is intentionally left as a placeholder per user request
    }

    /**
     * Get the admin options HTML
     * 
     * @return string
     */
    public function admin_options()
    {
        if ($this->instance_id) {
            ?>
            <table class="form-table">
                <?php $this->generate_settings_html($this->instance_form_fields); ?>
            </table>
            <?php
        }
    }
}