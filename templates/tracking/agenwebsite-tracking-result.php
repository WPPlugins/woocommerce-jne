<?php if (!$data['success']) : ?>
    <div class="error-tracking">
        <?php echo $data['message']; ?>
    </div>
<?php else : ?>
    <div class="aw-track">
        <style>
            .aw-track {
                --aw-ink: #1f3a5c;
                --aw-muted: #6a7684;
                --aw-faint: #9aa4b1;
                --aw-rail: #e4e8ed;
                --aw-node: #c8cfd8;
                --aw-gap: 30px;       /* vertical space between events */
                --aw-dot-offset: 10px; /* dot center from the top of its row */
                color: var(--aw-muted);
            }
            .aw-track, .aw-track * { box-sizing: border-box; }

            /* Summary header — hairline, no boxy card */
            .aw-track__summary {
                display: grid;
                gap: 7px;
                margin: 0 0 22px;
                padding: 0 0 18px;
                border-bottom: 1px solid #eef1f4;
            }
            .aw-track__row {
                display: flex;
                justify-content: space-between;
                align-items: baseline;
                gap: 18px;
                margin: 0;
                font-size: 13.5px;
                line-height: 1.5;
            }
            .aw-track__label { color: var(--aw-ink); }
            .aw-track__value { color: var(--aw-ink); font-weight: 600; text-align: right; }

            /* Timeline */
            .aw-track__list { margin: 0; }
            .aw-track__item {
                display: grid;
                grid-template-columns: 58px 24px 1fr;
                column-gap: 16px;
                align-items: start;
                padding-bottom: var(--aw-gap);
            }
            .aw-track__item:last-child { padding-bottom: 0; }

            /* Date column */
            .aw-track__when {
                display: flex;
                flex-direction: column;
                gap: 2px;
                padding-top: 1px;
                text-align: left;
            }
            .aw-track__date { font-size: 14px; font-weight: 500; color: var(--aw-faint); }
            .aw-track__time { font-size: 13px; color: #aab2bc; }

            /* Marker: continuous rail + node.
               Each rail runs from its own dot down to the next dot — it spans the
               row content plus the padding gap below it, so the line never breaks. */
            .aw-track__marker { position: relative; align-self: stretch; }
            .aw-track__marker::before {
                content: "";
                position: absolute;
                left: 50%;
                top: var(--aw-dot-offset);
                bottom: calc(-1 * (var(--aw-gap) + var(--aw-dot-offset)));
                width: 2px;
                transform: translateX(-50%);
                background: var(--aw-rail);
            }
            .aw-track__item:last-child .aw-track__marker::before { display: none; }
            .aw-track__node {
                position: absolute;
                left: 50%;
                top: 4px;
                width: 13px;
                height: 13px;
                border-radius: 50%;
                background: var(--aw-node);
                transform: translateX(-50%);
                z-index: 1;
            }

            /* Latest event — ink accent + pin head */
            .aw-track__item.is-latest .aw-track__node {
                top: 2px;
                width: 17px;
                height: 17px;
                background: var(--aw-ink);
            }
            .aw-track__item.is-latest .aw-track__node::after {
                content: "";
                position: absolute;
                left: 50%;
                top: 14px;
                width: 2px;
                height: 16px;
                border-radius: 3px;
                background: var(--aw-ink);
                transform: translateX(-50%);
            }
            .aw-track__item.is-latest .aw-track__date,
            .aw-track__item.is-latest .aw-track__time { color: var(--aw-ink); font-weight: 600; }

            /* Description */
            .aw-track__text {
                margin: 0;
                font-size: 16px;
                line-height: 1.55;
                color: var(--aw-muted);
            }
            .aw-track__item.is-latest .aw-track__text { color: var(--aw-ink); font-weight: 600; }
        </style>

        <div class="aw-track__summary">
            <p class="aw-track__row">
                <span class="aw-track__label"><?php echo __('Tanggal Dikirim', 'agenwebsite-shipping'); ?></span>
                <span class="aw-track__value"><?php echo aw_shipping_convert_date($header['shipment_date'], 'd M Y H:i'); ?></span>
            </p>
            <p class="aw-track__row">
                <span class="aw-track__label"><?php echo __('Tanggal Diterima', 'agenwebsite-shipping'); ?></span>
                <span class="aw-track__value"><?php echo !empty($header['received_date']) && strtotime($header['received_date']) ? aw_shipping_convert_date($header['received_date'], 'd M Y H:i') : '-'; ?></span>
            </p>
            <p class="aw-track__row">
                <span class="aw-track__label"><?php echo __('Nama Penerima', 'agenwebsite-shipping'); ?></span>
                <span class="aw-track__value"><?php echo esc_html($header['receiver_name'] ?? '-'); ?></span>
            </p>
        </div>

        <div class="aw-track__list">
            <?php foreach ($tracking as $i => $row): ?>
                <div class="aw-track__item<?php echo $i === 0 ? ' is-latest' : ''; ?>">
                    <div class="aw-track__when">
                        <span class="aw-track__date"><?php echo aw_shipping_convert_date($row['date'], 'd M'); ?></span>
                        <span class="aw-track__time"><?php echo aw_shipping_convert_date($row['date'], 'H:i'); ?></span>
                    </div>
                    <div class="aw-track__marker"><span class="aw-track__node"></span></div>
                    <p class="aw-track__text"><?php echo $row['description']; ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
