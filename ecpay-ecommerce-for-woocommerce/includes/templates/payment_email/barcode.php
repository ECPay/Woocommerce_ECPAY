<?php

defined('ABSPATH') || exit;

if ($order->get_payment_method() !== 'Wooecpay_Gateway_Barcode') {
    return;
}

$wooecpay_barcode1    = $order->get_meta('_ecpay_barcode_Barcode1');
$wooecpay_barcode2    = $order->get_meta('_ecpay_barcode_Barcode2');
$wooecpay_barcode3    = $order->get_meta('_ecpay_barcode_Barcode3');
$wooecpay_expire_raw  = $order->get_meta('_ecpay_barcode_ExpireDate');
$wooecpay_expire_date = ! empty($wooecpay_expire_raw) ? wc_string_to_datetime($wooecpay_expire_raw) : null;
?>
<section class="woocommerce-order-details">
    <h2 class="woocommerce-order-details__title">
        <?php esc_html_e('Payment info', 'ecpay-ecommerce-for-woocommerce'); ?>
    </h2>
    <table id="addresses" cellspacing="0" cellpadding="0" border="0" style="width: 100%;vertical-align: top;margin-bottom: 40px;padding: 0">
        <tbody>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('barcode one', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode1); ?>*</span>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('barcode two', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode2); ?>*</span>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('barcode three', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode3); ?>*</span>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('Payment deadline', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php
                    if ($wooecpay_expire_date) {
                        echo esc_html(
                            sprintf(
                                /* translators: 1: date, 2: time */
                                _x('%1$s %2$s', 'Datetime', 'ecpay-ecommerce-for-woocommerce'),
                                $wooecpay_expire_date->date_i18n(wc_date_format()),
                                $wooecpay_expire_date->date_i18n(wc_time_format())
                            )
                        );
                    }
                    ?>
                </td>
            </tr>
        </tbody>
    </table>
</section>