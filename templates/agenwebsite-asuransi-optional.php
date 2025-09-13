<div class="agenwebsite-asuransi-wrapper" style="clear:both; padding: 1em 0; border: 1px solid #ddd; background: #f9f9f9; margin: 1em 0; border-radius: 5px;">
	<style>
		.agenwebsite-asuransi-wrapper {
			display: flex;
			align-items: center;
			padding: 10px !important;
		}
		.agenwebsite-asuransi-checkbox {
			margin-right: 10px;
		}
		.agenwebsite-asuransi-label {
			font-weight: 500;
			color: #333;
			cursor: pointer;
			margin: 0 !important;
		}
		.agenwebsite-asuransi-label:hover {
			color: #0073aa;
		}
		.agenwebsite-asuransi-price {
			color: #0073aa;
			font-weight: bold;
			margin-left: 5px;
		}
		.agenwebsite-asuransi-info {
			font-size: 0.9em;
			color: #666;
			margin-left: auto;
			font-style: italic;
		}
	</style>
	
	<input type="checkbox" 
		   id="agenwebsite_insurance_checkbox" 
		   name="agenwebsite_insurance_checkbox" 
		   value="yes" 
		   class="agenwebsite-asuransi-checkbox">
	
	<label for="agenwebsite_insurance_checkbox" class="agenwebsite-asuransi-label">
		<?php echo $message_agenwebsite_asuransi; ?>
	</label>
	
	<input type="hidden" id="agenwebsite_insurance_price" value="<?php echo esc_attr($insurance_price); ?>">
	<input type="hidden" id="agenwebsite_product_id" value="<?php echo esc_attr($product_id); ?>">
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
	// Handle checkbox change
	$('#agenwebsite_insurance_checkbox').on('change', function() {
		var isChecked = $(this).is(':checked');
		var price = parseFloat($('#agenwebsite_insurance_price').val());
		
		// Visual feedback
		if (isChecked) {
			$('.agenwebsite-asuransi-wrapper').css({
				'background': '#e8f5e9',
				'border-color': '#4caf50'
			});
		} else {
			$('.agenwebsite-asuransi-wrapper').css({
				'background': '#f9f9f9',
				'border-color': '#ddd'
			});
		}
		
		// Update add to cart button text if needed
		var $button = $('.single_add_to_cart_button');
		if ($button.length) {
			var originalText = $button.data('original-text') || $button.text();
			if (!$button.data('original-text')) {
				$button.data('original-text', originalText);
			}
			
			if (isChecked) {
				$button.text(originalText + ' (+ Asuransi)');
			} else {
				$button.text(originalText);
			}
		}
	});
});
</script>