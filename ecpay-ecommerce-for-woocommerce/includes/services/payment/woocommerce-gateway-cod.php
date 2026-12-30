<?php

use Ecpay\Sdk\Exceptions\RtnException;
use Ecpay\Sdk\Factories\Factory;
use Helpers\Logistic\Wooecpay_Logistic_Helper;
use Helpers\Payment\Wooecpay_Payment_Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Wooecpay_Gateway_Cod extends Wooecpay_Gateway_Base {
    protected $logisticHelper;
    protected $paymentHelper;

    public function __construct() {
        add_filter('woocommerce_checkout_fields', array($this, 'cvs_info_process'), 100);
        add_action('woocommerce_thankyou_cod', array($this, 'thankyou_page'));
        add_filter('woocommerce_cod_process_payment_order_status', array($this, 'woocommerce_cod_pending_payment_order_status'), 1, 2);

        add_filter('woocommerce_get_checkout_order_received_url', array($this, 'redirect_url'), 1, 2);
        add_action('woocommerce_api_wooecpay_logistic_redirect_map_preprocessor', array($this, 'redirect_map_preprocessor'));
        add_action('woocommerce_api_wooecpay_logistic_map_response', array($this, 'logistic_map_response'));
        add_action('woocommerce_api_wooecpay_logistic_cancel_order_cod', array($this, 'cancel_order_cod'));

        // 載入共用
        $this->logisticHelper = new Wooecpay_Logistic_Helper;
        $this->paymentHelper  = new Wooecpay_Payment_Helper;
    }

    public function redirect_url($url, $orderInfo) {

        // 付款方式
        $payment_method = $orderInfo->get_payment_method();

        if ($payment_method == 'cod') {

            // 物流方式
            $shipping_method_id = $orderInfo->get_items('shipping');
            $shipping_method_id = reset($shipping_method_id);
            $shipping_method_id = $shipping_method_id ? $shipping_method_id->get_method_id() : '';

            // 紀錄訂單付款資訊進 DB
            $this->paymentHelper->insert_ecpay_orders_payment_status($orderInfo->get_id(), $payment_method, '', 1);

            if ($this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)) {
                $encryption_order_id  = $this->logisticHelper->encrypt_order_id($orderInfo->get_id());
                $redirect_cvs_map_url = $this->logisticHelper->get_permalink(WC()->api_request_url('wooecpay_logistic_redirect_map_preprocessor', true)) . 'id=' . $encryption_order_id;

                return $redirect_cvs_map_url;
            }
        }

        return $url;
    }

    public function redirect_map_preprocessor() {
        // 解析訂單編號
        $raw_id   = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
        $id       = str_replace(' ', '+', $raw_id);
        $order_id = $this->logisticHelper->decrypt_order_id($id);

        $order = wc_get_order($order_id);
        if (!$order) {
            exit;
        }

        $payment_method = $order->get_payment_method(); // 付款方式

        // 物流方式
        $shipping_method_id = $order->get_items('shipping');

        if (empty($shipping_method_id)) {
            $shippping_tag = false;
        } else {
            $shipping_method_id = reset($shipping_method_id);
            $shipping_method_id = $shipping_method_id->get_method_id();
            $shippping_tag      = true;
        }

        if (
            $payment_method == 'cod' &&
            $shippping_tag &&
            $this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)
        ) {
            $client_back_url   = $this->logisticHelper->get_permalink(WC()->api_request_url('wooecpay_logistic_map_response', true)) . 'id=' . $id;
            $api_logistic_info = $this->logisticHelper->get_ecpay_logistic_api_info('map');
            $MerchantTradeNo   = $this->logisticHelper->get_merchant_trade_no($order->get_id(), get_option('wooecpay_logistic_order_prefix'));
            $LogisticsType     = $this->logisticHelper->get_logistics_sub_type($shipping_method_id);

            try {
                $factory = new Factory([
                    'hashKey'    => $api_logistic_info['hashKey'],
                    'hashIv'     => $api_logistic_info['hashIv'],
                    'hashMethod' => 'md5',
                ]);
                $autoSubmitFormService = $factory->create('AutoSubmitFormWithCmvService');

                $input = [
                    'MerchantID'       => $api_logistic_info['merchant_id'],
                    'MerchantTradeNo'  => $MerchantTradeNo,
                    'LogisticsType'    => $LogisticsType['type'],
                    'LogisticsSubType' => $LogisticsType['sub_type'],
                    'IsCollection'     => 'Y',
                    'ServerReplyURL'   => $client_back_url,
                ];

                ecpay_log('轉導電子地圖 ' . print_r($input, true), 'D00001', $order_id);

                // SDK 產生的整頁自動送出表單 HTML
                $this->logisticHelper->output_autosubmit_form(
                    $autoSubmitFormService->generate($input, $api_logistic_info['action'])
                );

            } catch (RtnException $e) {
                // echo '(' . esc_html($e->getCode()) . ')' . esc_html($e->getMessage()) . PHP_EOL;
            }
        }

        exit;
    }

    public function logistic_map_response() {
        // 解析訂單編號
        $raw_id   = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
        $id       = str_replace(' ', '+', $raw_id);
        $order_id = $this->logisticHelper->decrypt_order_id($id);
        $order    = wc_get_order($order_id);
        if (!$order) {
            exit;
        }

        $payment_method     = $order->get_payment_method(); // 付款方式
        $shipping_method_id = $order->get_items('shipping'); // 物流方式

        if (empty($shipping_method_id)) {
            $shippping_tag = false;
        } else {
            $shipping_method_id = reset($shipping_method_id);
            $shipping_method_id = $shipping_method_id->get_method_id();
            $shippping_tag      = true;
        }

        if (
            $payment_method == 'cod' &&
            $shippping_tag &&
            $this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)
        ) {
            ecpay_log('貨到付款選擇門市回傳 ' . print_r($_POST, true), 'D00002', $order_id);

            // 判斷是否有回傳資訊
            if (isset($_POST['CVSStoreID'])) {

                $is_valid = true;

                // 是否啟用超商離島物流
                if (in_array('Wooecpay_Logistic_CVS_711', get_option('wooecpay_enabled_logistic_outside', []))) {
                    $cvs_outside = isset($_POST['CVSOutSide']) ? sanitize_text_field(wp_unslash($_POST['CVSOutSide'])) : '';
                    // 門市檢查
                    $is_valid = $this->logisticHelper->check_cvs_is_valid($shipping_method_id, $cvs_outside);
                }

                if ($is_valid) {

                    $CVSStoreID   = sanitize_text_field(wp_unslash($_POST['CVSStoreID']));
                    $CVSStoreName = isset($_POST['CVSStoreName']) ? sanitize_text_field(wp_unslash($_POST['CVSStoreName'])) : '';
                    $CVSAddress   = isset($_POST['CVSAddress']) ? sanitize_text_field(wp_unslash($_POST['CVSAddress'])) : '';
                    $CVSTelephone = isset($_POST['CVSTelephone']) ? sanitize_text_field(wp_unslash($_POST['CVSTelephone'])) : '';

                    // 驗證
                    if (mb_strlen($CVSStoreName, "utf-8") > 10) {
                        $CVSStoreName = mb_substr($CVSStoreName, 0, 10, "utf-8");
                    }
                    if (mb_strlen($CVSAddress, "utf-8") > 60) {
                        $CVSAddress = mb_substr($CVSAddress, 0, 60, "utf-8");
                    }
                    if (strlen($CVSTelephone) > 20) {
                        $CVSTelephone = substr($CVSTelephone, 0, 20);
                    }
                    if (strlen($CVSStoreID) > 10) {
                        $CVSStoreID = substr($CVSStoreID, 0, 10);
                    }

                    $order->set_shipping_company('');
                    $order->set_shipping_address_2('');
                    $order->set_shipping_city('');
                    $order->set_shipping_state('');
                    $order->set_shipping_postcode('');
                    $order->set_shipping_address_1($CVSAddress);

                    $order->update_meta_data('_ecpay_logistic_cvs_store_id', $CVSStoreID);
                    $order->update_meta_data('_ecpay_logistic_cvs_store_name', $CVSStoreName);
                    $order->update_meta_data('_ecpay_logistic_cvs_store_address', $CVSAddress);
                    $order->update_meta_data('_ecpay_logistic_cvs_store_telephone', $CVSTelephone);

                    $order->add_order_note(
                        sprintf(
                            /* translators: 1: CVS store name, 2: CVS store ID */
                            __('Change store %1$s (%2$s)', 'ecpay-ecommerce-for-woocommerce'),
                            $CVSStoreName,
                            $CVSStoreID
                        )
                    );
                    
                    $order->save();

                    $order->update_status('processing');

                    // 產生物流訂單
                    if ('yes' === get_option('wooecpay_enable_logistic_auto', 'yes')) {
                        ecpay_log('自動產生物流訂單', 'D00003', $order_id);
                        $this->logisticHelper->send_logistic_order_action($order_id, false);
                    }

                    // 轉到感謝頁面
                    $order_received_url = wc_get_endpoint_url('order-received', $order->get_id(), wc_get_checkout_url());
                    $order_received_url = add_query_arg('key', $order->get_order_key(), $order_received_url);

                    wp_safe_redirect($order_received_url);

                    exit;

                } else {

                    // 重導地圖API
                    $confirm_msg = __('The selected store does not match the chosen shipping method (Outlying Island/Main Island). Please select a different store or cancel the transaction and place a new order.', 'ecpay-ecommerce-for-woocommerce');

                    $redirect_cvs_map_url = $this->logisticHelper->get_permalink(WC()->api_request_url('wooecpay_logistic_redirect_map_preprocessor', true)) . 'id=' . $id;
                    $canceled_url = $this->logisticHelper->get_permalink(WC()->api_request_url('wooecpay_logistic_cancel_order_cod', true)) . 'id=' . $id;

                    // 提示訊息
                    echo '<script>';
                    echo '    if (confirm(' . wp_json_encode($confirm_msg) . ')) {';
                    echo '        window.location.href = ' . wp_json_encode(esc_url_raw($redirect_cvs_map_url)) . ';';
                    echo '    } else {';
                    echo '        window.location.href = ' . wp_json_encode(esc_url_raw($canceled_url)) . ';';
                    echo '    }';
                    echo '</script>';
                }
            }
        }

        exit;
    }

    public function woocommerce_cod_pending_payment_order_status($order_status, $order) {

        // 物流方式
        $shipping_method_id = $order->get_items('shipping');
        $shipping_method_id = reset($shipping_method_id);
        $shipping_method_id = $shipping_method_id ? $shipping_method_id->get_method_id() : '';

        if ($this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)) {
            $order_status = 'pending';
        }

        return $order_status;
    }

    // 修改必填欄位判斷
    public function cvs_info_process($fields) {
        $fields['shipping']['shipping_country']['required']   = false;
        $fields['shipping']['shipping_address_1']['required'] = false;
        $fields['shipping']['shipping_address_2']['required'] = false;
        $fields['shipping']['shipping_city']['required']      = false;
        $fields['shipping']['shipping_state']['required']     = false;
        $fields['shipping']['shipping_postcode']['required']  = false;

        return $fields;
    }

    // 取消訂單
    public function cancel_order_cod() {
        // 解析訂單編號
        $raw_id   = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
        $id       = str_replace(' ', '+', $raw_id);
        $order_id = $this->logisticHelper->decrypt_order_id($id);

        if (!$order = wc_get_order($order_id)) {
            return;
        }

        if ($order->get_status() !== 'failed') {
            // 更新訂單狀態及備註
            $order->update_status('failed');
            // 提示文字
            $order->add_order_note(__('The selected store does not match the chosen shipping method (Outlying Island/Main Island).', 'ecpay-ecommerce-for-woocommerce'));

            ecpay_log('取消貨到付款訂單', 'D00020', $order_id);
        }

        // 錯誤提示畫面
        $template_file = 'logistic/cvs_map_error.php';

        wp_enqueue_style(
            'wooecpay-cvs-map-error-fonts',
            'https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@100;300;400;500;700&display=swap',
            [],
            null
        );
        wp_enqueue_style(
            'wooecpay-cvs-map-error',
            WOOECPAY_PLUGIN_URL . 'public/css/cvs_map_error/cvs_map_error.css',
            [],
            WOOECPAY_VERSION
        );

        wp_enqueue_script('jquery');
        wp_enqueue_script(
            'wooecpay-cvs-map-error-actions',
            WOOECPAY_PLUGIN_URL . 'public/js/cvs_map_error/app/actions.js',
            ['jquery'],
            WOOECPAY_VERSION,
            true
        );
        wp_enqueue_script(
            'wooecpay-cvs-map-error-lottie',
            WOOECPAY_PLUGIN_URL . 'public/js/cvs_map_error/libs/lottie.min.js',
            [],
            WOOECPAY_VERSION,
            true
        );
        wp_add_inline_script(
            'wooecpay-cvs-map-error-lottie',
            'var svgContainer = document.getElementById("svgContainer");' .
                'var animItem = bodymovin.loadAnimation({' .
                    'wrapper: svgContainer, animType: "svg", loop: false, path: ' .
                    wp_json_encode(WOOECPAY_PLUGIN_URL . 'public/images/cvs_map_error/pay_fail.json') .
                '});',
            'after'
        );

        wc_get_template($template_file, ['back_url' => home_url()], '', WOOECPAY_PLUGIN_INCLUDE_DIR . '/templates/');

        exit;
    }

    // 感謝頁面(超商資訊)
    public function thankyou_page($order_id) {
        if (empty($order_id)) {
            return;
        }

        if (!$order = wc_get_order($order_id)) {
            return;
        }

        // 取出商店代號
        $CVSStoreID = $order->get_meta('_ecpay_logistic_cvs_store_id');

        if (!empty($CVSStoreID)) {
            ecpay_log('貨到付款 Thankyou page', 'D00010', $order_id);

            $template_file = 'logistic/cvs_map.php';

            if (isset($template_file)) {
                $args = array(
                    'order' => $order,
                );

                wc_get_template($template_file, $args, '', WOOECPAY_PLUGIN_INCLUDE_DIR . '/templates/');
            }
        }
    }
}

$plugin_cod = new Wooecpay_Gateway_Cod();