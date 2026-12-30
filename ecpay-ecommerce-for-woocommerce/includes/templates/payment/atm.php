<?php

defined('ABSPATH') || exit;

if ($order->get_payment_method() !== 'Wooecpay_Gateway_Atm') {
    return;
}

$wooecpay_bank_code   = $order->get_meta('_ecpay_atm_BankCode');
$wooecpay_v_account   = $order->get_meta('_ecpay_atm_vAccount');
$wooecpay_expire_raw  = $order->get_meta('_ecpay_atm_ExpireDate');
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
                    <?php esc_html_e('Bank', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($wooecpay_bank_code); ?>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Bank code', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($wooecpay_bank_code); ?>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('ATM Bank account', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php
                    echo wp_kses(
                        wordwrap(esc_html($wooecpay_v_account), 4, '<span> </span>', true),
                        ['span' => []]
                    );
                    ?>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Payment deadline', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php
                    if ($wooecpay_expire_date) {
                        echo esc_html($wooecpay_expire_date->date_i18n(wc_date_format()));
                    }
                    ?>
                </td>
            </tr>
        </tbody>
    </table>
</section>