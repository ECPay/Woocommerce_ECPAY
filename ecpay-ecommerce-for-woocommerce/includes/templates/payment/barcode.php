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
    <table class="woocommerce-table woocommerce-table--payment-details payment_details">
        <tbody>
            <tr>
                <td>
                    <?php esc_html_e('Barcode 1', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode1); ?>*</span>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Barcode 2', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode2); ?>*</span>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Barcode 3', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <span class="code39">*<?php echo esc_html($wooecpay_barcode3); ?>*</span>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Payment deadline', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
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