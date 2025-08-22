<?php
/**
 * Integration Settings Page
 *
 * @package AgenWebsite Shipping
 * @since 2.1.10
 */

if (!defined('ABSPATH')) {
    exit;
}

$integrations = [
    'jne' => [
        'title' => 'JNE Integration',
        'logo_text' => 'JNE',
        'logo_color' => '#011364',
        'description' => 'Integrasi otomatis dengan JNE untuk pengiriman order secara langsung dari alamat bisnis Anda. Fitur ini memungkinkan pembuatan AWB (Resi) otomatis dan penjemputan paket langsung ke lokasi Anda.',
        'features' => [
            'Pembuatan AWB otomatis',
            'Request pickup ke alamat bisnis',
            'Tracking real-time',
            'Integrasi seamless dengan AgenWebsite Shipping'
        ],
    'url' => 'https://www.agenwebsite.com/products/agenwebsite-jne-integration/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=integration-jne',
        'status' => 'available'
    ],
    'jnt' => [
        'title' => 'J&T Integration',
        'logo_text' => 'J&T',
        'logo_color' => '#ff0000',
        'description' => 'Integrasi otomatis dengan J&T Express untuk kemudahan pengiriman dari lokasi bisnis Anda. Dapatkan nomor resi otomatis dan layanan pickup yang terintegrasi dengan sistem Anda.',
        'features' => [
            'Pembuatan AWB otomatis',
            'Request pickup ke alamat bisnis',
            'Tracking real-time',
            'Integrasi seamless dengan AgenWebsite Shipping'
        ],
    'url' => 'https://www.agenwebsite.com/products/agenwebsite-jnt-integration/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=integration-jnt',
        'status' => 'available'
    ],
    'anteraja' => [
        'title' => 'AnterAja Integration',
        'logo_text' => 'AnterAja',
        'logo_color' => '#ed0677',
        'description' => 'Integrasi otomatis dengan AnterAja untuk solusi pengiriman yang cepat dan efisien. Nikmati kemudahan pembuatan resi otomatis dan layanan pickup langsung ke alamat bisnis Anda.',
        'features' => [
            'Pembuatan AWB otomatis',
            'Request pickup ke alamat bisnis',
            'Tracking real-time',
            'Integrasi seamless dengan AgenWebsite Shipping'
        ],
    'url' => 'https://www.agenwebsite.com/products/agenwebsite-anteraja-integration/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=integration-anteraja',
        'status' => 'available'
    ],
    'paxel' => [
        'title' => 'Paxel Integration',
        'logo_text' => 'Paxel',
        'logo_color' => '#5e50a1',
        'description' => 'Integrasi otomatis dengan Paxel untuk solusi pengiriman yang cepat dan efisien. Nikmati kemudahan pembuatan resi otomatis dan layanan pickup langsung ke alamat bisnis Anda.',
        'features' => [
            'Pembuatan AWB otomatis',
            'Request pickup ke alamat bisnis',
            'Tracking real-time',
            'Integrasi seamless dengan AgenWebsite Shipping'
        ],
    'url' => 'https://www.agenwebsite.com/products/agenwebsite-paxel-integration/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=integration-paxel',
        'status' => 'available'
    ]
];
?>

<div class="aw-integration-wrapper">
    <div class="integration-header">
        <h2>
            <span class="dashicons dashicons-admin-plugins"></span>
            Integrasi Resmi Kurir
        </h2>
        <p class="integration-subtitle">
            Tingkatkan efisiensi bisnis Anda dengan integrasi langsung ke sistem kurir. 
            Otomatisasi pembuatan resi dan request pickup untuk menghemat waktu dan tenaga.
        </p>
    </div>

    <div class="integration-cards">
        <?php foreach ($integrations as $key => $integration) : ?>
            <div class="integration-card <?php echo $integration['status']; ?>">
                <div class="card-header">
                    <div class="courier-logo-text" style="background-color: <?php echo $integration['logo_color']; ?>">
                        <?php echo $integration['logo_text']; ?>
                    </div>
                    <h3><?php echo $integration['title']; ?></h3>
                    <?php if ($integration['status'] === 'available') : ?>
                        <span class="status-badge available">Tersedia</span>
                    <?php else : ?>
                        <span class="status-badge coming-soon">Segera Hadir</span>
                    <?php endif; ?>
                </div>
                
                <div class="card-content">
                    <p class="integration-description"><?php echo $integration['description']; ?></p>
                    
                    <div class="features-list">
                        <h4>Fitur Utama:</h4>
                        <ul>
                            <?php foreach ($integration['features'] as $feature) : ?>
                                <li>
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php echo $feature; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                
                <div class="card-footer">
                    <?php if ($integration['status'] === 'available') : ?>
                        <a href="<?php echo $integration['url']; ?>" target="_blank" class="button button-primary integration-button">
                            <span class="dashicons dashicons-external"></span>
                            Pelajari Selengkapnya
                        </a>
                    <?php else : ?>
                        <button class="button button-disabled" disabled>
                            <span class="dashicons dashicons-clock"></span>
                            Segera Hadir
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="integration-info-section">
        <div class="info-card">
            <h3>
                <span class="dashicons dashicons-info-outline"></span>
                Mengapa Menggunakan Integrasi Resmi?
            </h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="dashicons dashicons-clock"></span>
                    <h4>Hemat Waktu</h4>
                    <p>Otomatisasi proses pembuatan resi dan request pickup menghemat waktu operasional hingga 70%.</p>
                </div>
                <div class="info-item">
                    <span class="dashicons dashicons-admin-network"></span>
                    <h4>Terintegrasi Penuh</h4>
                    <p>Bekerja seamless dengan AgenWebsite Shipping tanpa perlu setup tambahan yang rumit.</p>
                </div>
                <div class="info-item">
                    <span class="dashicons dashicons-shield-alt"></span>
                    <h4>Aman & Terpercaya</h4>
                    <p>Koneksi API yang aman dengan enkripsi data untuk melindungi informasi bisnis Anda.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="integration-cta">
        <h3>Siap untuk mengotomatisasi pengiriman Anda?</h3>
        <p>Pilih integrasi kurir yang sesuai dengan kebutuhan bisnis Anda dan mulai tingkatkan efisiensi operasional.</p>
    <a href="https://www.agenwebsite.com/products/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=integration-all-products" target="_blank" class="button button-hero">
            Lihat Semua Produk Integrasi
        </a>
    </div>
</div>

<style>
/* Integration Page Styles */
.aw-integration-wrapper {
    padding: 20px 0;
    max-width: 1200px;
}

.integration-header {
    text-align: center;
    margin-bottom: 40px;
}

.integration-header h2 {
    font-size: 28px;
    color: #1e293b;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.integration-header h2 .dashicons {
    font-size: 32px;
    width: 32px;
    height: 32px;
}

.integration-subtitle {
    font-size: 16px;
    color: #64748b;
    max-width: 600px;
    margin: 0 auto;
    line-height: 1.6;
}

/* Integration Cards Grid */
.integration-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 25px;
    margin-bottom: 50px;
}

.integration-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 0;
    transition: all 0.3s ease;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    min-height: 480px;
}

.integration-card:hover {
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    transform: translateY(-2px);
}

.card-header {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    padding: 25px;
    text-align: center;
    position: relative;
    border-bottom: 1px solid #e5e7eb;
}

.courier-logo-text {
    height: 80px;
    margin: 0 auto 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    color: white;
    font-size: 24px;
    font-weight: bold;
    text-transform: uppercase;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.card-header h3 {
    margin: 0;
    font-size: 20px;
    color: #1e293b;
}

.status-badge {
    position: absolute;
    top: 15px;
    right: 15px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-badge.available {
    background: #10b981;
    color: white;
}

.status-badge.coming-soon {
    background: #f59e0b;
    color: white;
}

.card-content {
    padding: 25px;
    flex: 1;
    display: flex;
    flex-direction: column;
}

.integration-description {
    font-size: 14px;
    color: #64748b;
    line-height: 1.6;
    margin-bottom: 20px;
    min-height: 80px;
}

.features-list h4 {
    font-size: 14px;
    color: #334155;
    margin-bottom: 12px;
    font-weight: 600;
}

.features-list ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.features-list li {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    font-size: 13px;
    color: #475569;
}

.features-list .dashicons {
    color: #10b981;
    font-size: 16px;
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

.card-footer {
    padding: 20px 25px;
    background: #f8fafc;
    border-top: 1px solid #e5e7eb;
    text-align: center;
}

.integration-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    padding: 8px 20px;
    text-decoration: none;
}

.integration-button .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
    margin: 6px 5px 6px 0;
}

.button-disabled {
    cursor: not-allowed;
    opacity: 0.6;
}

/* Info Section */
.integration-info-section {
    margin: 50px 0;
}

.info-card {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #3b82f6;
    border-radius: 12px;
    padding: 30px;
}

.info-card h3 {
    font-size: 22px;
    color: #1e40af;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 25px;
}

.info-item {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.info-item .dashicons {
    font-size: 32px;
    width: 32px;
    height: 32px;
    color: #3b82f6;
    margin-bottom: 10px;
}

.info-item h4 {
    font-size: 16px;
    color: #1e293b;
    margin: 10px 0;
}

.info-item p {
    font-size: 13px;
    color: #64748b;
    line-height: 1.5;
    margin: 0;
}

/* CTA Section */
.integration-cta {
    background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
    color: white;
    padding: 40px;
    border-radius: 12px;
    text-align: center;
    margin-top: 50px;
}

.integration-cta h3 {
    font-size: 24px;
    margin-bottom: 10px;
    color: white;
}

.integration-cta p {
    font-size: 16px;
    margin-bottom: 25px;
    opacity: 0.9;
}

.button-hero {
    background: white !important;
    color: #1e293b !important;
    font-size: 16px !important;
    padding: 12px 30px !important;
    font-weight: 600;
    border: none !important;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.button-hero:hover {
    background: #f8fafc !important;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(0,0,0,0.2);
}

/* Responsive */
@media (max-width: 768px) {
    .integration-cards {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .info-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .integration-cta {
        padding: 30px 20px;
    }
}
</style>