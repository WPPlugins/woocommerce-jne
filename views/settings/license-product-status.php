<?php
/**
 * Admin View: Section - AgenWebsite Product Status with License Management
 */

if ($data['success']) {
    $icon = 'good.png';
} else {
    $icon = 'bad.png';
}

// Get current license data for the form
$current_options = aw_shipping_options();
$license_code = $current_options['license'] ?? '';
$mock_license = '';
if (!empty($license_code)) {
    $len = strlen($license_code);
    $mock_license = substr($license_code, 0, 9) . str_repeat('*', $len - 2) . substr($license_code, $len - 1, 0);
}
?>

<!-- License Management Section - Ultra Thin Design -->
<tr class="aw-license-management-row">
    <td colspan="3" class="aw-license-management-cell">
        <div class="aw-license-form-container">
            <form action="" method="POST" class="aw-license-form">
                <input type="hidden" name="page" value="agenwebsite_shipping">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="tab" value="license">
                
                <div class="aw-license-input-section">
                    <div class="aw-license-field-group">
                        <label for="agenwebsite_shipping_license" class="aw-license-label">
                            <span class="aw-label-text">Kode Lisensi</span>
                            <?php if ($license_code) : ?>
                                <span class="aw-license-status aw-status-active">✓ Aktif</span>
                            <?php else: ?>
                                <span class="aw-license-status aw-status-inactive">⚠ Belum Aktif</span>
                            <?php endif; ?>
                        </label>
                        
                        <div class="aw-license-input-wrapper">
                            <input <?php echo !$mock_license ? 'name="agenwebsite_shipping[license]"' : '' ?> 
                                   type="text"
                                   id="agenwebsite_shipping_license"
                                   class="aw-license-input"
                                   value="<?php echo $mock_license ?? ''; ?>"
                                   <?php echo $license_code ? 'disabled' : ''; ?>
                                   autocomplete="off"
                                   placeholder="<?php echo $license_code ? 'Lisensi tersembunyi untuk keamanan' : 'Masukkan kode lisensi Anda'; ?>"/>
                            
                            <div class="aw-license-actions">
                                <?php if ($license_code) : ?>
                                    <button type="button" class="aw-button aw-button-secondary aw-button-small aw-deactivate-btn" id="aw-deactivate-license-btn">
                                        <span class="dashicons dashicons-dismiss"></span>
                                        Deaktivasi
                                    </button>
                                    <input type="hidden" name="deaktivasi" id="aw-deactivate-input" value="">
                                <?php else: ?>
                                    <button type="submit" class="aw-button aw-button-primary aw-button-small">
                                        <span class="dashicons dashicons-yes-alt"></span>
                                        Aktivasi
                                    </button>
                                    <a href="https://www.agenwebsite.com/products/agenwebsite-shipping?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=status-table-license" 
                                       target="_blank" class="aw-button aw-button-secondary aw-button-small aw-get-license-btn">
                                        <span class="dashicons dashicons-external"></span>
                                        Dapatkan Lisensi
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <p class="aw-license-description">
                            <?php if ($license_code) : ?>
                                Lisensi aktif dan terkoneksi ke server AgenWebsite. 
                                <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=status-table-account" target="_blank" class="aw-account-link">Kelola akun →</a>
                            <?php else: ?>
                                Masukkan kode lisensi dari 
                                <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=status-table-account" target="_blank" class="aw-account-link">halaman akun AgenWebsite</a> Anda.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </form>
        </div>
    </td>
</tr>

<!-- Status Information Row -->
<tr class="aw-status-info-row">
    <td colspan="3" class="load_status">
        <div style="display:flex;justify-content: center;align-items: center">
            <img src="<?php echo aw_shipping_plugin_url() . '/assets/images/' . $icon; ?>" alt="status" style="margin-right: 5px;">
            <span><b><?php echo $data['message']; ?></b></span>
        </div>
    </td>
</tr>
<?php
if ($data['success']) {
    foreach ($data['result'] as $title => $value) {

        // replace dash to space
        $value = ($title == 'basis_kota') ? str_replace('-', ' ', $value) : $value;

        // replace underscore to space
        $title = str_replace('_', ' ', $title);

        // not print value array
        $no_print = array('code', 'message');

        // convert format
        if ($title == 'expire date')
            $value = aw_shipping_convert_date($value, 'd M Y');

        // loop value from api
        if (!in_array($title, $no_print)) {
            $class = 'yes';
            if ($title == 'response time') {
                if ($value > intval(1000)) {
                    $class = 'no';
                }

                $value = $value . 'ms';
            }
            echo '<tr>';
            echo '<td>' . ucfirst($title) . '</td>';
            echo '<td><mark class="' . $class . '">' . ucfirst($value) . '</mark></td>';
            echo '<td></td>';
            echo '</tr>';
        }
    }
    ?>
<?php } ?>

<style>
/* Ultra-Thin License Deactivation Modal */
.aw-license-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 999999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.aw-modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(2px);
}

.aw-modal-container {
    position: relative;
    background: #ffffff;
    border-radius: 8px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
    max-width: 480px;
    width: 100%;
    max-height: 90vh;
    overflow: hidden;
    animation: modalSlideUp 0.3s ease-out;
    border: 1px solid #e5e7eb;
}

@keyframes modalSlideUp {
    from {
        opacity: 0;
        transform: translateY(20px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* Modal Header */
.aw-modal-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 16px 20px;
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border-bottom: 1px solid #f59e0b;
}

.aw-modal-icon {
    font-size: 20px;
    flex-shrink: 0;
}

.aw-modal-header h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: #92400e;
    flex: 1;
    line-height: 1.3;
}

.aw-modal-close {
    background: none;
    border: none;
    color: #92400e;
    cursor: pointer;
    padding: 4px;
    border-radius: 3px;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.aw-modal-close:hover {
    background: rgba(146, 64, 14, 0.1);
}

.aw-modal-close .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
}

/* Modal Body */
.aw-modal-body {
    padding: 20px;
    overflow-y: auto;
    max-height: 60vh;
}

.aw-warning-content {
    text-align: left;
}

.aw-warning-title {
    margin: 0 0 12px;
    font-size: 15px;
    font-weight: 600;
    color: #1f2937;
    line-height: 1.4;
}

.aw-warning-description {
    margin: 0 0 16px;
    font-size: 13px;
    color: #6b7280;
    line-height: 1.5;
}

/* Impact List */
.aw-impact-list {
    margin: 16px 0;
}

.aw-impact-item {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 8px;
    padding: 6px 0;
    font-size: 12px;
    color: #374151;
    line-height: 1.4;
}

.aw-impact-item:last-child {
    margin-bottom: 0;
}

.aw-impact-icon {
    font-size: 14px;
    flex-shrink: 0;
    margin-top: 1px;
}

/* Reactivation Note */
.aw-reactivation-note {
    background: #f0f9ff;
    border: 1px solid #e0f2fe;
    border-radius: 6px;
    padding: 10px;
    margin-top: 16px;
}

.aw-reactivation-note p {
    margin: 0;
    font-size: 12px;
    color: #0369a1;
    line-height: 1.4;
}

.aw-reactivation-note strong {
    color: #075985;
}

/* Modal Footer */
.aw-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 16px 20px;
    background: #f9fafb;
    border-top: 1px solid #e5e7eb;
}

.aw-modal-footer .aw-button {
    padding: 6px 14px;
    font-size: 12px;
    min-height: 26px;
    display: flex;
    align-items: center;
    gap: 4px;
    border-radius: 4px;
    transition: all 0.2s ease;
}

.aw-modal-footer .dashicons {
    font-size: 12px;
    width: 12px;
    height: 12px;
}

/* Responsive Design */
@media (max-width: 520px) {
    .aw-modal-container {
        margin: 10px;
        max-width: none;
    }
    
    .aw-modal-header {
        padding: 14px 16px;
    }
    
    .aw-modal-header h3 {
        font-size: 15px;
    }
    
    .aw-modal-body {
        padding: 16px;
    }
    
    .aw-modal-footer {
        padding: 14px 16px;
        flex-direction: column;
    }
    
    .aw-modal-footer .aw-button {
        width: 100%;
        justify-content: center;
    }
}
</style>

