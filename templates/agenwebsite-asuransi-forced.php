<div class="agenwebsite-asuransi-wrapper agenwebsite-asuransi-forced" style="clear:both; padding: 1em; border: 2px solid #4caf50; background: #e8f5e9; margin: 1em 0; border-radius: 5px;">
	<style>
		.agenwebsite-asuransi-forced {
			display: flex;
			align-items: center;
			justify-content: space-between;
		}
		.agenwebsite-asuransi-icon {
			width: 24px;
			height: 24px;
			background: #4caf50;
			border-radius: 50%;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			margin-right: 10px;
			color: white;
			font-weight: bold;
		}
		.agenwebsite-asuransi-message {
			font-weight: 500;
			color: #2e7d32;
			align-items: center;
			flex: 1;
		}
		.agenwebsite-asuransi-badge {
			background: #4caf50;
			color: white;
			padding: 3px 8px;
			border-radius: 3px;
			font-size: 0.85em;
			font-weight: bold;
			text-transform: uppercase;
		}
	</style>
	
	<div class="agenwebsite-asuransi-message">
		<span class="agenwebsite-asuransi-icon">✓</span>
		<?php echo $message_agenwebsite_asuransi; ?>
	</div>
	
	<span class="agenwebsite-asuransi-badge">
		Wajib
	</span>
	
	<input type="hidden" name="agenwebsite_insurance_forced" value="yes">
	<input type="hidden" id="agenwebsite_insurance_price" value="<?php echo esc_attr($insurance_price); ?>">
</div>