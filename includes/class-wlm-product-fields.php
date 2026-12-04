<?php
/**
 * Product fields class for custom meta fields
 *
 * @package WooLieferzeitenManager
 */

if (!defined('ABSPATH')) {
    exit;
}

class WLM_Product_Fields {
    /**
     * Constructor
     */
    public function __construct() {
        // Add product fields
        add_action('woocommerce_product_options_inventory_product_data', array($this, 'add_product_fields'));
        add_action('woocommerce_admin_process_product_object', array($this, 'save_product_fields'));

        // Add variation fields
        add_action('woocommerce_variation_options_pricing', array($this, 'add_variation_fields'), 10, 3);
        add_action('woocommerce_save_product_variation', array($this, 'save_variation_fields'), 10, 2);

        // Protect this field when written through REST, imports or WooCommerce metadata.
        add_action('added_post_meta', array($this, 'validate_saved_available_from'), 10, 4);
        add_action('updated_post_meta', array($this, 'validate_saved_available_from'), 10, 4);
        add_action('woocommerce_before_product_object_save', array($this, 'validate_product_available_from'));
    }

    /**
     * Keep only a real calendar date that is today or later in the WordPress timezone.
     *
     * @param mixed $value Manual availability date.
     * @return string Valid date or an empty string.
     */
    public static function normalize_available_from($value) {
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)) {
            return '';
        }

        if (!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return '';
        }

        return strcmp($value, current_time('Y-m-d')) >= 0 ? $value : '';
    }

    /**
     * Read the manual date and remove an expired or malformed stored value.
     * The calculated availability date is deliberately left untouched.
     *
     * @param int $product_id Product or variation ID.
     * @return string Valid manual date or an empty string.
     */
    public static function get_valid_available_from($product_id) {
        $value = get_post_meta($product_id, '_wlm_available_from', true);
        $valid_value = self::normalize_available_from($value);

        if ($value !== '' && $valid_value === '') {
            delete_post_meta($product_id, '_wlm_available_from', $value);
        }

        return $valid_value;
    }

    /**
     * Remove invalid manual dates after metadata writes, regardless of their source.
     *
     * @param int $meta_id Meta ID.
     * @param int $product_id Product or variation ID.
     * @param string $meta_key Meta key.
     * @param mixed $value Stored value.
     */
    public function validate_saved_available_from($meta_id, $product_id, $meta_key, $value) {
        if ($meta_key !== '_wlm_available_from') {
            return;
        }

        if (!in_array(get_post_type($product_id), array('product', 'product_variation'), true)) {
            return;
        }

        if (self::normalize_available_from($value) === '') {
            delete_post_meta($product_id, $meta_key, $value);
        }
    }

    /**
     * Keep WooCommerce's in-memory metadata consistent before saving products/variations.
     *
     * @param WC_Product $product Product or variation object.
     */
    public function validate_product_available_from($product) {
        if ($product->meta_exists('_wlm_available_from') && self::normalize_available_from($product->get_meta('_wlm_available_from', true, 'edit')) === '') {
            $product->delete_meta_data('_wlm_available_from');
        }
    }

    /**
     * Add product fields to inventory tab
     */
    public function add_product_fields() {
        global $product_object;

        echo '<div class="options_group wlm-product-fields">';
        echo '<h3>' . esc_html__('Lieferzeiten', 'woo-lieferzeiten-manager') . '</h3>';

        // Available from date
        woocommerce_wp_text_input(array(
            'id' => '_wlm_available_from',
            'label' => __('Lieferbar ab', 'woo-lieferzeiten-manager'),
            'desc_tip' => true,
            'description' => __('Datum, ab dem das Produkt verfügbar ist (Format: YYYY-MM-DD). Wird automatisch berechnet, wenn nicht gesetzt.', 'woo-lieferzeiten-manager'),
            'type' => 'date',
            'value' => self::get_valid_available_from($product_object->get_id())
        ));

        // Lead time in days
        $settings = get_option('wlm_settings', array());
        $default_lead_time = isset($settings['default_lead_time']) ? $settings['default_lead_time'] : '';
        $attribute_standard = class_exists('WLM_Attribute_Lead_Time') ? WLM_Attribute_Lead_Time::standard_details($product_object, $settings) : null;
        if ($attribute_standard && $attribute_standard['matched']) {
            $default_lead_time = $attribute_standard['days'];
        }
        $product_lead_time = get_post_meta($product_object->get_id(), '_wlm_lead_time_days', true);
        
        woocommerce_wp_text_input(array(
            'id' => '_wlm_lead_time_days',
            'label' => __('Lieferzeit (Tage)', 'woo-lieferzeiten-manager'),
            'desc_tip' => true,
            'description' => __('Anzahl der Werktage bis zur Verfügbarkeit. Wird zur automatischen Berechnung des "Berechnetes Verfügbarkeitsdatum" verwendet.', 'woo-lieferzeiten-manager'),
            'type' => 'number',
            'custom_attributes' => array(
                'step' => '1',
                'min' => '0'
            ),
            'value' => $product_lead_time,
            'placeholder' => ($default_lead_time || ($attribute_standard && $attribute_standard['matched'])) ? sprintf(__('Standard: %s Tage', 'woo-lieferzeiten-manager'), $default_lead_time) : ''
        ));
        
        // Calculated availability date (read-only)
        $calculated_date = get_post_meta($product_object->get_id(), '_wlm_calculated_available_date', true);
        $calculated_date_display = $calculated_date ? date_i18n(get_option('date_format'), strtotime($calculated_date)) : __('Noch nicht berechnet (Cronjob ausführen)', 'woo-lieferzeiten-manager');
        
        ?>
        <p class="form-field _wlm_calculated_available_date_display_field">
            <label for="_wlm_calculated_available_date_display">
                <?php echo esc_html__('Berechnetes Verfügbarkeitsdatum', 'woo-lieferzeiten-manager'); ?>
                <span class="woocommerce-help-tip" data-tip="<?php echo esc_attr__('Automatisch berechnet basierend auf "Lieferzeit (Tage)". Wird täglich per Cronjob aktualisiert. Nur-Lesen.', 'woo-lieferzeiten-manager'); ?>"></span>
            </label>
            <input type="text" 
                   id="_wlm_calculated_available_date_display" 
                   name="_wlm_calculated_available_date_display" 
                   value="<?php echo esc_attr($calculated_date_display); ?>" 
                   class="short" 
                   readonly="readonly" 
                   style="background-color: #f0f0f0; cursor: not-allowed;">
        </p>
        <?php

        // Max visible stock
        $default_max_visible = isset($settings['max_visible_stock']) ? $settings['max_visible_stock'] : '';
        $product_max_visible = get_post_meta($product_object->get_id(), '_wlm_max_visible_stock', true);
        
        woocommerce_wp_text_input(array(
            'id' => '_wlm_max_visible_stock',
            'label' => __('Maximal sichtbarer Bestand', 'woo-lieferzeiten-manager'),
            'desc_tip' => true,
            'description' => __('Maximale Anzahl, die im Frontend angezeigt wird. Leer lassen für globale Einstellung.', 'woo-lieferzeiten-manager'),
            'type' => 'number',
            'custom_attributes' => array(
                'step' => '1',
                'min' => '0'
            ),
            'value' => $product_max_visible,
            'placeholder' => $default_max_visible ? sprintf(__('Standard: %s', 'woo-lieferzeiten-manager'), $default_max_visible) : ''
        ));

        echo '</div>';
    }

    /**
     * Save product fields
     *
     * @param WC_Product $product Product object.
     */
    public function save_product_fields($product) {
        // Save available from date
        if (isset($_POST['_wlm_available_from'])) {
            $available_from = self::normalize_available_from(sanitize_text_field($_POST['_wlm_available_from']));
            if ($available_from === '') {
                $product->delete_meta_data('_wlm_available_from');
            } else {
                $product->update_meta_data('_wlm_available_from', $available_from);
            }
        }

        // Save lead time
        if (isset($_POST['_wlm_lead_time_days'])) {
            $lead_time = absint($_POST['_wlm_lead_time_days']);
            $product->update_meta_data('_wlm_lead_time_days', $lead_time);
        }

        // Save max visible stock
        if (isset($_POST['_wlm_max_visible_stock'])) {
            $max_visible = absint($_POST['_wlm_max_visible_stock']);
            $product->update_meta_data('_wlm_max_visible_stock', $max_visible);
        }
    }

    /**
     * Add variation fields
     *
     * @param int $loop Loop index.
     * @param array $variation_data Variation data.
     * @param WP_Post $variation Variation post object.
     */
    public function add_variation_fields($loop, $variation_data, $variation) {
        echo '<div class="wlm-variation-fields">';

        // Available from date
        woocommerce_wp_text_input(array(
            'id' => '_wlm_available_from[' . $loop . ']',
            'name' => '_wlm_available_from[' . $loop . ']',
            'label' => __('Lieferbar ab', 'woo-lieferzeiten-manager'),
            'desc_tip' => true,
            'description' => __('Datum, ab dem die Variante verfügbar ist (Format: YYYY-MM-DD).', 'woo-lieferzeiten-manager'),
            'type' => 'date',
            'value' => self::get_valid_available_from($variation->ID),
            'wrapper_class' => 'form-row form-row-full'
        ));

        // Lead time in days
        $attribute_standard = class_exists('WLM_Attribute_Lead_Time') ? WLM_Attribute_Lead_Time::standard_details($variation->ID) : null;
        woocommerce_wp_text_input(array(
            'id' => '_wlm_lead_time_days[' . $loop . ']',
            'name' => '_wlm_lead_time_days[' . $loop . ']',
            'label' => __('Lieferzeit (Tage)', 'woo-lieferzeiten-manager'),
            'desc_tip' => true,
            'description' => __('Anzahl der Werktage bis zur Verfügbarkeit.', 'woo-lieferzeiten-manager'),
            'type' => 'number',
            'custom_attributes' => array(
                'step' => '1',
                'min' => '0'
            ),
            'value' => get_post_meta($variation->ID, '_wlm_lead_time_days', true),
            'placeholder' => ($attribute_standard && $attribute_standard['matched']) ? sprintf(__('Standard: %s Tage', 'woo-lieferzeiten-manager'), $attribute_standard['days']) : '',
            'wrapper_class' => 'form-row form-row-full'
        ));

        echo '</div>';
    }

    /**
     * Save variation fields
     *
     * @param int $variation_id Variation ID.
     * @param int $loop Loop index.
     */
    public function save_variation_fields($variation_id, $loop) {
        // Save available from date
        if (isset($_POST['_wlm_available_from'][$loop])) {
            $available_from = self::normalize_available_from(sanitize_text_field($_POST['_wlm_available_from'][$loop]));
            if ($available_from === '') {
                delete_post_meta($variation_id, '_wlm_available_from');
            } else {
                update_post_meta($variation_id, '_wlm_available_from', $available_from);
            }
        }

        // Save lead time
        if (isset($_POST['_wlm_lead_time_days'][$loop])) {
            $lead_time = absint($_POST['_wlm_lead_time_days'][$loop]);
            update_post_meta($variation_id, '_wlm_lead_time_days', $lead_time);
        }
    }
}
