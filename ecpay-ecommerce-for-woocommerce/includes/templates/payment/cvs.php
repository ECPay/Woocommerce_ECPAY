<?php

defined('ABSPATH') || exit;

if ($order->get_payment_method() !== 'Wooecpay_Gateway_Cvs') {
    return;
}

$wooecpay_payment_no  = $order->get_meta('_ecpay_cvs_PaymentNo');
$wooecpay_expire_raw  = $order->get_meta('_ecpay_cvs_ExpireDate');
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
                    <?php esc_html_e('CVS No', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($wooecpay_payment_no); ?>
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