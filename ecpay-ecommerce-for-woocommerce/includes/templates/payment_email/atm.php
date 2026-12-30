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

    <table id="addresses" cellspacing="0" cellpadding="0" border="0" style="width: 100%;vertical-align: top;margin-bottom: 40px;padding: 0">
        <tbody>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('Bank', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php echo esc_html($wooecpay_bank_code); ?>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('Bank code', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php echo esc_html($wooecpay_bank_code); ?>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('ATM No', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php
                    echo wp_kses(
                        wordwrap(esc_html($wooecpay_v_account), 4, '<span> </span>', true),
                        ['span' => []]
                    );
                    ?>
                </td>
            </tr>
            <tr>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
                    <?php esc_html_e('Payment deadline', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td class="td" scope="col" style="color: #636363;border: 1px solid #e5e5e5;vertical-align: middle;padding: 12px;text-align: left">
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