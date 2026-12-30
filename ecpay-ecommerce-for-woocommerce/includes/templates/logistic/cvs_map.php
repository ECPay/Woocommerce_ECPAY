<?php

defined('ABSPATH') || exit;

?>
<section>
    <h2>
        <?php esc_html_e('Ecpay CVS info', 'ecpay-ecommerce-for-woocommerce'); ?>
    </h2>
    <table>
        <tbody>
            <tr>
                <td>
                    <?php esc_html_e('Ecpay CVS store id', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($order->get_meta('_ecpay_logistic_cvs_store_id')); ?>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Ecpay CVS store name', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($order->get_meta('_ecpay_logistic_cvs_store_name')); ?>
                </td>
            </tr>
            <tr>
                <td>
                    <?php esc_html_e('Ecpay CVS store address', 'ecpay-ecommerce-for-woocommerce'); ?>
                </td>
                <td>
                    <?php echo esc_html($order->get_meta('_ecpay_logistic_cvs_store_address')); ?>
                </td>
            </tr>
        </tbody>
    </table>
</section>