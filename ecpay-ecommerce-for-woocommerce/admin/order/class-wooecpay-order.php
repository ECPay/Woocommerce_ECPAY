<?php

use Ecpay\Sdk\Exceptions\RtnException;
use Ecpay\Sdk\Factories\Factory;
use Helpers\Invoice\Wooecpay_Invoice_Helper;
use Helpers\Logger\Wooecpay_Logger;
use Helpers\Logistic\Wooecpay_Logistic_Helper;
use Helpers\Payment\Wooecpay_Payment_Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Wooecpay_Order
{
    protected $loggerHelper;
    protected $logisticHelper;
    protected $paymentHelper;
    protected $invoiceHelper;

    public function __construct()
    {
        // 載入共用
        $this->loggerHelper   = new Wooecpay_Logger;
        $this->logisticHelper = new Wooecpay_Logistic_Helper;
        $this->paymentHelper  = new Wooecpay_Payment_Helper;
        $this->invoiceHelper  = new Wooecpay_Invoice_Helper;

        if (is_admin()) {
            add_action('admin_enqueue_scripts', [$this, 'wooecpay_register_scripts']);

            if ('yes' === get_option('wooecpay_enabled_payment', 'yes')) {
                add_action('woocommerce_admin_billing_fields', [$this, 'custom_order_meta'], 10, 1);
                add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'add_address_meta'], 10, 1);

                add_action('woocommerce_admin_order_data_after_order_details', [$this, 'add_payment_info'], 10, 1);
                add_action('woocommerce_admin_order_data_after_order_details', [$this, 'check_order_status_cancel']);
                add_action('woocommerce_admin_order_data_after_order_details', [$this, 'check_order_is_duplicate_payment']);

                add_action('manage_shop_order_posts_custom_column', [$this, 'custom_orders_list_column_content'], 20, 2);

                add_action('wp_ajax_duplicate_payment_complete', [$this, 'ajax_duplicate_payment_complete']);
            }

            if ('yes' === get_option('wooecpay_enabled_logistic', 'yes')) {
                add_action('woocommerce_admin_order_data_after_shipping_address', [$this, 'logistic_button_display']);
                add_action('wp_ajax_send_logistic_order_action', [$this, 'ajax_send_logistic_order_action']);

                add_action('woocommerce_process_shop_order_meta', [$this, 'order_update_sync_shipping_phone'], 60);

                if (in_array('Wooecpay_Logistic_Home_Tcat', get_option('wooecpay_enabled_logistic_outside', []))) {
                    add_action('pre_post_update', [$this, 'ecpay_validate_logistic_fields'], 10, 2);
                }
            }

            if ('yes' === get_option('wooecpay_enabled_invoice', 'yes')) {
                add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'add_invoice_meta'], 11, 1);

                // 手動開立
                add_action('wp_ajax_send_invoice_create', [$this, 'ajax_send_invoice_create']);

                // 手動作廢
                add_action('wp_ajax_send_invoice_invalid', [$this, 'ajax_send_invoice_invalid']);

                // 自動作廢
                if ('auto_cancel' === get_option('wooecpay_enabled_cancel_invoice_auto', 'manual')) {
                    add_action('woocommerce_order_status_cancelled', [$this, 'auto_invoice_invalid']);
                    add_action('woocommerce_order_status_refunded', [$this, 'auto_invoice_invalid']);
                }
            }

            // 清理 Log
            add_action('wp_ajax_clear_ecpay_debug_log', [$this, 'ajax_clear_ecpay_debug_log']);
        }

        if ('yes' === get_option('wooecpay_enabled_invoice', 'yes')) {
            // 自動開立
            if ('auto_paid' === get_option('wooecpay_enabled_invoice_auto', 'manual')) {
                add_action('woocommerce_order_status_processing', [$this, 'auto_invoice_create']);
                // 添加虛擬商品支持：訂單狀態變為完成時也觸發
                add_action('woocommerce_order_status_completed', [$this, 'auto_invoice_create_on_completed']);
                // 添加payment complete hook支援（某些支付方式會使用）
                add_action('woocommerce_payment_complete', [$this, 'auto_invoice_create_on_payment_complete']);
            }
        }
    }

    /**
     * 訂單頁面新增完整地址
     */
    public function custom_order_meta($fields)
    {
        $fields['full-address'] = [
            'label'         => __('Full address', 'ecpay-ecommerce-for-woocommerce'),
            'show'          => true,
            'wrapper_class' => 'form-field-wide full-address',
        ];

        return $fields;
    }

    /**
     * 訂單頁面姓名欄位格式調整
     */
    public function add_address_meta($order)
    {
        echo '<style>.order_data_column:nth-child(2) .address p:first-child {display: none;}</style>';

        $shipping_method_id = $order->get_items('shipping');
        if (! empty($shipping_method_id)) {
            $shipping_method_id = reset($shipping_method_id);
            $shipping_method_id = $shipping_method_id->get_method_id();
        }
        if ($this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)) {
            echo '<style>.logistic_csv_info {display: inline-block;}</style>';
        } else {
            echo '<style>.logistic_button_display {display: inline-block;}</style>';
        }

        echo '<p><strong>帳單姓名:<br/></strong>' . esc_html( $order->get_billing_last_name() . ' ' . $order->get_billing_first_name() ) . '</p>';
    }

    /**
     * 訂單金流資訊回傳
     */
    public function add_payment_info($order)
    {
        $payment_method = $order->get_payment_method();

        echo '<p>&nbsp;</p>';
        echo '<h3>' . esc_html__('Gateway info', 'ecpay-ecommerce-for-woocommerce') . '</h3>';

        echo '<p><strong>' . esc_html__('Payment Type', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_payment_method_title()) . '</p>';

        switch ($payment_method) {
            case 'Wooecpay_Gateway_Credit':
            case 'Wooecpay_Gateway_Dca':
                echo '<p><strong>信用卡前六碼:&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_card6no', true)) . '</p>';
                echo '<p><strong>信用卡後四碼:&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_card4no', true)) . '</p>';
                break;
            case 'Wooecpay_Gateway_Credit_Installment':
                echo '<p><strong>期數:&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_payment_number_of_periods', true)) . '數</p>';
                break;
            case 'Wooecpay_Gateway_Atm':
                echo '<p><strong>' . esc_html__('Bank code', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_atm_BankCode', true)) . '</p>';
                echo '<p><strong>' . esc_html__('ATM No', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_atm_vAccount', true)) . '</p>';
                echo '<p><strong>' . esc_html__('Payment deadline', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_atm_ExpireDate', true)) . '</p>';
                break;
            case 'Wooecpay_Gateway_Cvs':
                echo '<p><strong>' . esc_html__('CVS No', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_cvs_PaymentNo', true)) . '</p>';
                echo '<p><strong>' . esc_html__('Payment deadline', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_cvs_ExpireDate', true)) . '</p>';
                break;
            case 'Wooecpay_Gateway_Barcode':
                echo '<p><strong>' . esc_html__('barcode one', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_barcode_Barcode1', true)) . '</p>';
                echo '<p><strong>' . esc_html__('barcode two', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_barcode_Barcode2', true)) . '</p>';
                echo '<p><strong>' . esc_html__('barcode three', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_barcode_Barcode3', true)) . '</p>';
                echo '<p><strong>' . esc_html__('Payment deadline', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_barcode_ExpireDate', true)) . '</p>';
                break;
            case 'Wooecpay_Gateway_Twqr':
                echo '<p><strong>' . esc_html__('TWQR trade no', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_twqr_trad_no', true)) . '</p>';
                break;
            case 'Wooecpay_Gateway_Bnpl':
                // 撈取 PaymentType
                $payment_type = $order->get_meta('_ecpay_PaymentType', true);
                if (empty($payment_type)) {
                    $payment_type = $this->paymentHelper->get_ecpay_order_payment_field($order->get_id(), 'PaymentType');
                }

                if (!empty($payment_type)) {
                    $payment_type_parts = explode('_', $payment_type);
                    $bnpl_provider      = isset($payment_type_parts[1]) ? strtoupper($payment_type_parts[1]) : '';
                    echo '<p><strong>' . esc_html__('BNPL Provider', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($bnpl_provider) . '</p>';
                }

                echo '<p><strong>' . esc_html__('BNPL Trade No', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_bnpl_BNPLTradeNo', true)) . '</p>';
                echo '<p><strong>' . esc_html__('BNPL Installment', 'ecpay-ecommerce-for-woocommerce') . ':&nbsp;</strong>' . esc_html($order->get_meta('_ecpay_bnpl_BNPLInstallment', true)) . '</p>';
                break;
            default:
                break;
        }
    }

    /**
     * 無效訂單狀態更新
     *
     * @return void
     */
    public function check_order_status_cancel($order)
    {

        $query_trade_tag = $order->get_meta('_wooecpay_query_trade_tag', true);

        if ($query_trade_tag == 0) {
            // 判斷訂單狀態
            $order_status = $order->get_status();
            if (
                $order_status == 'on-hold' ||
                $order_status == 'pending'
            ) {

                // 判斷金流方式
                $payment_method = $order->get_payment_method();
                $ecpay_payment = ['Wooecpay_Gateway_Credit', 'Wooecpay_Gateway_Credit_Installment', 'Wooecpay_Gateway_Webatm', 'Wooecpay_Gateway_Atm', 'Wooecpay_Gateway_Cvs', 'Wooecpay_Gateway_Barcode', 'Wooecpay_Gateway_Applepay', 'Wooecpay_Gateway_Dca', 'Wooecpay_Gateway_Twqr', 'Wooecpay_Gateway_Weixin', 'Wooecpay_Gateway_Jkopay', 'Wooecpay_Gateway_Ipass'];

                if (in_array($payment_method, $ecpay_payment)) {
                    // 判斷是否超過指定時間或自訂的保留時間
                    // 計算訂單建立時間是否超過指定時間
                    if (
                        $payment_method == 'Wooecpay_Gateway_Credit' ||
                        $payment_method == 'Wooecpay_Gateway_Credit_Installment'
                    ) {
                        $offset = 60; // 信用卡
                    } else {
                        $offset = 30; // 非信用卡
                    }

                    // 若使用者自訂的保留時間 > 綠界時間，則使用使用者設定的時間
                    // 取得保留庫存時間
                    $hold_stock_minutes = empty(get_option('woocommerce_hold_stock_minutes')) ? 0 : get_option('woocommerce_hold_stock_minutes');

                    if ($hold_stock_minutes > $offset) {
                        $offset = $hold_stock_minutes;
                    }

                    $date_created = $order->get_date_created()->getTimestamp(); // 訂單建立時間
                    $dateCompare  = strtotime('- ' . $offset . ' minute');

                    // 反查綠界訂單記錄API
                    if ($date_created <= $dateCompare) {

                        $api_payment_query_trade_info = $this->paymentHelper->get_ecpay_payment_api_info('QueryTradeInfo');
                        $merchant_trade_no            = $order->get_meta('_wooecpay_payment_merchant_trade_no', true);

                        try {

                            $factory = new Factory([
                                'hashKey' => $api_payment_query_trade_info['hashKey'],
                                'hashIv'  => $api_payment_query_trade_info['hashIv'],
                            ]);

                            $postService = $factory->create('PostWithCmvVerifiedEncodedStrResponseService');

                            $input = [
                                'MerchantID'      => $api_payment_query_trade_info['merchant_id'],
                                'MerchantTradeNo' => $merchant_trade_no,
                                'TimeStamp'       => time(),
                            ];

                            $response = $postService->post($input, $api_payment_query_trade_info['action']);

                            // 逾期交易失敗
                            if (isset($response['TradeStatus']) && $response['TradeStatus'] == 10200095) {

                                // 更新訂單狀態/備註
                                $order->add_order_note('逾期訂單自動取消');

                                $order->update_status('cancelled');
                                $order->update_meta_data('_wooecpay_query_trade_tag', 1);

                                $order->save();
                            }
                        } catch (RtnException $e) {
                            echo '(' . esc_html($e->getCode()) . ')' . esc_html($e->getMessage()) . PHP_EOL;
                        }
                    }
                }
            }
        }
    }

    /**
     * 訂單發票資訊顯示
     */
    public function add_invoice_meta($order)
    {

        if ($order) {

            $wooecpay_invoice_carruer_type        = $order->get_meta('_wooecpay_invoice_carruer_type', true);
            $wooecpay_invoice_type                = $order->get_meta('_wooecpay_invoice_type', true);
            $wooecpay_invoice_customer_identifier = $order->get_meta('_wooecpay_invoice_customer_identifier', true);
            $wooecpay_invoice_customer_company    = $order->get_meta('_wooecpay_invoice_customer_company', true);
            $wooecpay_invoice_love_code           = $order->get_meta('_wooecpay_invoice_love_code', true);
            $wooecpay_invoice_carruer_num         = $order->get_meta('_wooecpay_invoice_carruer_num', true);

            $wooecpay_invoice_no            = $order->get_meta('_wooecpay_invoice_no', true);
            $wooecpay_invoice_date          = $order->get_meta('_wooecpay_invoice_date', true);
            $wooecpay_invoice_random_number = $order->get_meta('_wooecpay_invoice_random_number', true);

            $wooecpay_invoice_issue_type = $order->get_meta('_wooecpay_invoice_issue_type', true);
            $wooecpay_invoice_tsr        = $order->get_meta('_wooecpay_invoice_tsr', true);
            $wooecpay_invoice_process    = $order->get_meta('_wooecpay_invoice_process', true);

            $order_status = $order->get_status();

            // 開立發票按鈕顯示判斷
            $invoice_create_button = false;

            if (empty($wooecpay_invoice_process) &&
                ($order_status == 'processing' || $order_status == 'completed')
            ) {
                $invoice_create_button = true;
            }

            // 作廢發票按鈕顯示判斷
            $invoice_invalid_button = false;
            if (! empty($wooecpay_invoice_process) &&
                ($order_status == 'cancelled' || $order_status == 'refunded')
            ) {
                $invoice_invalid_button = true;
            }

            // 顯示
            echo '<div class="logistic_button_display">';
            echo '<h3>發票資訊</h3>';
            echo '<p><strong>發票號碼:</strong>' . esc_html($wooecpay_invoice_no) . '</p>';
            echo '<p><strong>開立時間:</strong>' . esc_html($wooecpay_invoice_date) . '</p>';
            echo '<p><strong>隨機碼:</strong>' . esc_html($wooecpay_invoice_random_number) . '</p>';

            switch ($wooecpay_invoice_issue_type) {
                case '1':
                    $wooecpay_invoice_issue_type_dsp = '一般開立發票';
                    echo '<p><strong>開立方式:</strong>' . esc_html($wooecpay_invoice_issue_type_dsp) . '</p>';
                    break;

                case '2':
                    $wooecpay_invoice_issue_type_dsp = '延遲開立發票';
                    echo '<p><strong>開立方式:</strong>' . esc_html($wooecpay_invoice_issue_type_dsp) . '</p>';
                    echo '<p><strong>交易單號:</strong>' . esc_html($wooecpay_invoice_tsr) . '</p>';
                    break;
                default:
                    break;
            }

            if (isset($this->invoiceHelper->invoiceCarruerType[$wooecpay_invoice_carruer_type])) {
                echo '<p><strong>開立類型:</strong>' . esc_html($this->invoiceHelper->invoiceCarruerType[$wooecpay_invoice_carruer_type]) . '</p>';
            }

            if (isset($this->invoiceHelper->invoiceType[$wooecpay_invoice_type])) {
                echo '<p><strong>發票開立:</strong>' . esc_html($this->invoiceHelper->invoiceType[$wooecpay_invoice_type]) . '</p>';
            }

            switch ($wooecpay_invoice_type) {
                case Wooecpay_Invoice_Helper::INVOICE_TYPE_PERSONAL:
                    if (! empty($wooecpay_invoice_carruer_num)) {
                        echo '<p><strong>載具編號:</strong>' . esc_html($wooecpay_invoice_carruer_num) . '</p>';
                    }
                    break;

                case Wooecpay_Invoice_Helper::INVOICE_TYPE_COMPANY:
                    echo '<p><strong>公司行號:</strong>' . esc_html($wooecpay_invoice_customer_company) . '</p>';
                    echo '<p><strong>統一編號:</strong>' . esc_html($wooecpay_invoice_customer_identifier) . '</p>';

                    // 公司發票存入載具
                    if (isset($this->invoiceHelper->invoiceCarruerType[$wooecpay_invoice_carruer_type]) && $this->invoiceHelper->invoiceCarruerType[$wooecpay_invoice_carruer_type] == '手機條碼') {
                        echo '<p><strong>載具編號:</strong>' . esc_html($wooecpay_invoice_carruer_num) . '</p>';
                    }
                    break;

                case Wooecpay_Invoice_Helper::INVOICE_TYPE_DONATE:
                    echo '<p><strong>愛心碼:</strong>' . esc_html($wooecpay_invoice_love_code) . '</p>';
                    break;
            }

            // 開立發票按鈕顯示判斷
            if ($invoice_create_button) {
                echo '<input class="button" type="button" value="開立發票" onclick="wooecpayCreateInvoice(' . absint($order->get_id()) . ');">';
            }

            // 作廢發票按鈕顯示判斷
            if ($invoice_invalid_button) {
                echo '<input class="button" type="button" value="作廢發票" onclick="wooecpayInvalidInvoice(' . absint($order->get_id()) . ');">';
            }

            echo '</div>';
        }
    }

    /**
     * 複寫聯絡電話至收件人電話
     */
    public function order_update_sync_shipping_phone($post_id)
    {
        if ($order = wc_get_order($post_id)) {
            $shipping_phone = (! empty($order->get_shipping_phone())) ?: $order->get_billing_phone();

            $order->update_meta_data('wooecpay_shipping_phone', $shipping_phone);
            $order->save();
        }
    }

    public function ecpay_validate_logistic_fields($post_id, $data)
    {
        if ($order = wc_get_order($post_id)) {
            // 取得物流方式
            $shipping_items = $order->get_items('shipping');
            if (empty($shipping_items)) {
                return;
            }
            $shipping_item      = reset($shipping_items);
            $shipping_method_id = $shipping_item->get_method_id();

            // 驗證運送方式的縣/市欄位
            $shipping_state = isset($_POST['_shipping_state'])
                ? sanitize_text_field(wp_unslash($_POST['_shipping_state']))
                : '';

            // 宅配黑貓
            if (in_array($shipping_method_id, ['Wooecpay_Logistic_Home_Tcat', 'Wooecpay_Logistic_Home_Tcat_Outside'])) {
                // 比對運送方式與地址
                $result = $this->logisticHelper->is_available_state_home_tcat($shipping_method_id, $shipping_state);
                if (! $result) {
                    // 比對失敗，中斷執行程序不更新訂單
                    wp_die(
                        esc_html__('The order update failed as the selected store does not match the chosen shipping method (Outlying Island/Main Island).', 'ecpay-ecommerce-for-woocommerce'),
                        esc_html__('Order Save Error', 'ecpay-ecommerce-for-woocommerce'),
                        ['response' => 400]
                    );
                }
            }
        }
    }

    /**
     * 註冊JS
     */
    public function wooecpay_register_scripts()
    {
        wp_register_script(
            'wooecpay_main',
            WOOECPAY_PLUGIN_URL . 'public/js/wooecpay-main.js',
            [],
            '1.0.3',
            true
        );

        // 載入js
        wp_enqueue_script('wooecpay_main');

        // 傳遞 AJAX URL 和 Nonce
        wp_localize_script('wooecpay_main', 'wooecpay_ajax', [
            'nonce' => wp_create_nonce('ecpay_clear_log_nonce'), // 產生 Nonce
            'order_action_nonce' => wp_create_nonce('wooecpay_order_action_nonce'),
        ]);
    }

    /**
     * 產生物流相關按鈕顯示
     */
    public function logistic_button_display($order)
    {
        if ($order) {

            // 取得物流方式
            $shipping_method_id = $order->get_items('shipping');

            if ($shipping_method_id) {
                $shipping_method_id = reset($shipping_method_id);
                $shipping_method_id = $shipping_method_id->get_method_id();

                $order_status = $order->get_status();

                // 地圖按鈕顯示判斷
                if (true) {
                    // 按鈕顯示旗標
                    $map_button = false;

                    // 判斷物流方式是否允許變更門市
                    if (
                        ($order_status == 'on-hold' || $order_status == 'processing') &&
                        $this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)
                    ) {
                        // 狀態判斷是否已經建立綠界物流單 AllPayLogisticsID
                        $ecpay_logistic_AllPayLogisticsID = $order->get_meta('_wooecpay_logistic_AllPayLogisticsID', true);

                        if (empty($ecpay_logistic_AllPayLogisticsID)) {
                            $map_button = true;
                        }
                    }
                }

                // 物流訂單按鈕判斷
                if (true) {
                    $logistic_order_button = true;

                    // 判斷是否為綠界物流
                    if ($this->logisticHelper->is_ecpay_logistics($shipping_method_id)) {
                        if ($this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)) {
                            // 狀態判斷 _ecpay_logistic_cvs_store_id門市代號不存在
                            $ecpay_logistic_cvs_store_id = $order->get_meta('_ecpay_logistic_cvs_store_id', true);

                            if (empty($ecpay_logistic_cvs_store_id)) {
                                $logistic_order_button = false;
                            }
                        }

                    } else {
                        $logistic_order_button = false;
                    }

                    // 已經存在AllPayLogisticsID 關閉按鈕
                    $AllPayLogisticsID = $order->get_meta('_wooecpay_logistic_AllPayLogisticsID', true);

                    if (! empty($AllPayLogisticsID)) {
                        $logistic_order_button = false;
                    }

                    if ($order_status != 'on-hold' && $order_status != 'processing') {
                        $logistic_order_button = false;
                    }
                }

                // 列印訂單按鈕判斷
                if (true) {
                    $logistic_print_button = false;

                    // 已經存在AllPayLogisticsID 關閉按鈕
                    $AllPayLogisticsID = $order->get_meta('_wooecpay_logistic_AllPayLogisticsID', true);

                    if (! empty($AllPayLogisticsID)) {
                        $logistic_print_button = true;
                    }
                }

                // 判斷是否為綠界物流
                if ($this->logisticHelper->is_ecpay_logistics($shipping_method_id)) {
                    // 判斷是否為超商取貨
                    if ($this->logisticHelper->is_ecpay_cvs_logistics($shipping_method_id)) {
                        echo '<div class="logistic_csv_info">';
                        echo '<h3>超商資訊</h3>';
                        echo '<p><strong>超商編號:</strong>' . esc_html($order->get_meta('_ecpay_logistic_cvs_store_id', true)) . '</p>';
                        echo '<p><strong>超商名稱:</strong>' . esc_html($order->get_meta('_ecpay_logistic_cvs_store_name', true)) . '</p>';

                        if ('yes' === get_option('wooecpay_keep_logistic_phone', 'yes')) {
                            echo '<p><strong>收件人電話:</strong>' . esc_html($order->get_meta('wooecpay_shipping_phone', true)) . '</p>';
                        }
                        echo '</div>';
                    }

                    echo '<div class="logistic_button_display">';
                    echo '<h3>物流單資訊</h3>';

                    if (true) {
                        echo '<p><strong>廠商交易編號:</strong>' . esc_html($order->get_meta('_wooecpay_logistic_merchant_trade_no', true)) . '</p>';
                        echo '<p><strong>綠界物流編號:</strong>' . esc_html($order->get_meta('_wooecpay_logistic_AllPayLogisticsID', true)) . '</p>';
                        echo '<p><strong>寄貨編號:</strong>' . esc_html($order->get_meta('_wooecpay_logistic_CVSPaymentNo', true)) . '</p>';
                        echo '<p><strong>托運單號:</strong>' . esc_html($order->get_meta('_wooecpay_logistic_BookingNote', true)) . '</p>';
                    }

                    // 允許輸出的表單 HTML 白名單（共用給地圖與列印按鈕）
                    $allowed_form_html = [
                        'form'  => [
                            'id'     => true,
                            'name'   => true,
                            'method' => true,
                            'action' => true,
                            'target' => true,
                        ],
                        'input' => [
                            'type'  => true,
                            'name'  => true,
                            'value' => true,
                            'id'    => true,
                        ],
                    ];

                    // 產生地圖按鈕
                    if ($map_button) {
                        // 組合地圖FORM
                        $form_map = $this->logisticHelper->generate_ecpay_map_form($shipping_method_id, $order->get_id());
                        $form_map = str_replace('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>', '', $form_map);
                        $form_map = str_replace('</body></html>', '', $form_map);
                        $form_map = str_replace('<script type="text/javascript">document.getElementById("ecpay-form").submit();</script>', '', $form_map);

                        echo '</form>';
                        echo wp_kses($form_map, $allowed_form_html);
                        echo '<input class="button" type="button" onclick="ecpayChangeStore();" value="變更門市" />&nbsp;&nbsp;';
                    }

                    // 產生按鈕
                    if ($logistic_order_button) {
                        echo '<input class="button" type="button" value="建立物流訂單" onclick="ecpayCreateLogisticsOrder(' . absint($order->get_id()) . ');">';
                    }

                    // 列印訂單按鈕判斷
                    if ($logistic_print_button) {
                        $api_logistic_info = $this->logisticHelper->get_ecpay_logistic_api_info('print', $shipping_method_id);

                        $AllPayLogisticsID = $order->get_meta('_wooecpay_logistic_AllPayLogisticsID', true);
                        $CVSPaymentNo      = $order->get_meta('_wooecpay_logistic_CVSPaymentNo', true);
                        $CVSValidationNo   = $order->get_meta('_wooecpay_logistic_CVSValidationNo', true);

                        // 組合送綠界物流列印參數
                        $inputPrint['MerchantID']        = $api_logistic_info['merchant_id'];
                        $inputPrint['AllPayLogisticsID'] = $AllPayLogisticsID;

                        switch ($shipping_method_id) {

                            case 'Wooecpay_Logistic_CVS_711':
                            case 'Wooecpay_Logistic_CVS_711_Outside':
                                $inputPrint['CVSPaymentNo']    = $CVSPaymentNo;
                                $inputPrint['CVSValidationNo'] = $CVSValidationNo;
                                break;

                            case 'Wooecpay_Logistic_CVS_Family':
                            case 'Wooecpay_Logistic_CVS_Hilife':
                            case 'Wooecpay_Logistic_CVS_Okmart':
                                $inputPrint['CVSPaymentNo'] = $CVSPaymentNo;
                                break;

                            case 'Wooecpay_Logistic_Home_Tcat':
                            case 'Wooecpay_Logistic_Home_Tcat_Outside':
                            case 'Wooecpay_Logistic_Home_Ecan':
                            case 'Wooecpay_Logistic_Home_Post':
                                break;

                            default:
                                break;
                        }

                        try {
                            $factory = new Factory([
                                'hashKey'    => $api_logistic_info['hashKey'],
                                'hashIv'     => $api_logistic_info['hashIv'],
                                'hashMethod' => 'md5',
                            ]);

                            $autoSubmitFormService = $factory->create('AutoSubmitFormWithCmvService');

                            $form_print = $autoSubmitFormService->generate($inputPrint, $api_logistic_info['action'], '_Blank', 'ecpay_print');
                            $form_print = str_replace('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>', '', $form_print);
                            $form_print = str_replace('</body></html>', '', $form_print);
                            $form_print = str_replace('<script type="text/javascript">document.getElementById("ecpay_print").submit();</script>', '', $form_print);

                            echo '</form>';
                            echo wp_kses($form_print, $allowed_form_html);

                        } catch (RtnException $e) {
                            echo '(' . esc_html($e->getCode()) . ')' . esc_html($e->getMessage()) . PHP_EOL;
                        }

                        echo '<input class="button" type="button" onclick="ecpayLogisticPrint();" value="列印物流單" />&nbsp;&nbsp;';
                    }

                    echo '</div>';
                }
            }
        }
    }

    /**
     * 產生物流訂單
     */
    public function ajax_send_logistic_order_action()
    {
        // 1. 驗證 Nonce (防 CSRF)
        check_ajax_referer('wooecpay_order_action_nonce', 'security');

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (! $order_id || ! current_user_can('edit_shop_order', $order_id)) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
            return;
        }

        ecpay_log('手動產生物流訂單', 'B00008', $order_id);

        $this->logisticHelper->send_logistic_order_action($order_id);

        wp_die();
    }

    /**
     * 手動開立發票
     */
    public function ajax_send_invoice_create()
    {
        // 1. 驗證 Nonce
        check_ajax_referer('wooecpay_order_action_nonce', 'security');

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (! $order_id || ! current_user_can('edit_shop_order', $order_id)) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
            return;
        }

        if ($order = wc_get_order($order_id)) {
            ecpay_log('手動開立發票', 'C00001', $order_id);
            $this->invoiceHelper->invoice_create($order);
        }

        wp_die();
    }

    /**
     * 自動開立發票
     */
    public function auto_invoice_create($order_id)
    {
        if ($order = wc_get_order($order_id)) {
            // 檢查是否已經開立過發票
            $wooecpay_invoice_process = $order->get_meta('_wooecpay_invoice_process', true);
            
            // 記錄觸發信息
            $trigger_info = 'Hook 觸發: woocommerce_order_status_processing | ' .
                           '訂單狀態: ' . $order->get_status() . ' | ' .
                           '發票處理狀態: ' . ($wooecpay_invoice_process ?: '未設置') . ' | ' .
                           '發票類型: ' . ($order->get_meta('_wooecpay_invoice_type', true) ?: '未設置');
            
            ecpay_log('自動開立發票 - ' . $trigger_info, 'C00002', $order_id);
            $this->invoiceHelper->invoice_create($order);
        } else {
            ecpay_log('自動開立發票失敗 - 無法取得訂單', 'C00002', $order_id);
        }

    }

    /**
     * 訂單完成時的自動開立發票（虛擬商品支持）
     */
    public function auto_invoice_create_on_completed($order_id)
    {
        if ($order = wc_get_order($order_id)) {
            // 檢查是否已經開立過發票
            $wooecpay_invoice_process = $order->get_meta('_wooecpay_invoice_process', true);
            
            // 記錄觸發信息
            $trigger_info = 'Hook 觸發: woocommerce_order_status_completed | ' .
                           '訂單狀態: ' . $order->get_status() . ' | ' .
                           '發票處理狀態: ' . ($wooecpay_invoice_process ?: '未設置') . ' | ' .
                           '發票類型: ' . ($order->get_meta('_wooecpay_invoice_type', true) ?: '未設置');
            
            ecpay_log('自動開立發票(completed) - ' . $trigger_info, 'C00002', $order_id);
            $this->invoiceHelper->invoice_create($order);
        } else {
            ecpay_log('自動開立發票(completed)失敗 - 無法取得訂單', 'C00002', $order_id);
        }
    }

    /**
     * 支付完成時的自動開立發票（特定支付方式支持）
     */
    public function auto_invoice_create_on_payment_complete($order_id)
    {
        if ($order = wc_get_order($order_id)) {
            // 檢查是否已經開立過發票
            $wooecpay_invoice_process = $order->get_meta('_wooecpay_invoice_process', true);
            
            // 記錄觸發信息
            $trigger_info = 'Hook 觸發: woocommerce_payment_complete | ' .
                           '訂單狀態: ' . $order->get_status() . ' | ' .
                           '發票處理狀態: ' . ($wooecpay_invoice_process ?: '未設置') . ' | ' .
                           '發票類型: ' . ($order->get_meta('_wooecpay_invoice_type', true) ?: '未設置');
            
            ecpay_log('自動開立發票(payment_complete) - ' . $trigger_info, 'C00002', $order_id);
            $this->invoiceHelper->invoice_create($order);
        } else {
            ecpay_log('自動開立發票(payment_complete)失敗 - 無法取得訂單', 'C00002', $order_id);
        }
    }

    /**
     * 手動作廢發票
     */
    public function ajax_send_invoice_invalid()
    {
        // 1. 驗證 Nonce
        check_ajax_referer('wooecpay_order_action_nonce', 'security');

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (! $order_id || ! current_user_can('edit_shop_order', $order_id)) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
            return;
        }

        if ($order = wc_get_order($order_id)) {
            ecpay_log('手動作廢發票', 'C00003', $order_id);
            $this->invoiceHelper->invoice_invalid($order);
        }

        wp_die();
    }

    /**
     * 自動作廢發票
     */
    public function auto_invoice_invalid($order_id)
    {
        if ($order = wc_get_order($order_id)) {
            ecpay_log('自動作廢發票', 'C00004', $order_id);
            $this->invoiceHelper->invoice_invalid($order);
        }

    }

    /**
     * 調整後台訂單列表頁欄位內容
     */
    public function custom_orders_list_column_content($column, $post_id)
    {
        switch ($column) {
            case 'order_number':
                if ($order = wc_get_order($post_id)) {
                    // 檢查訂單是否可能有綠界訂單重複付款情形
                    $is_duplicate_payment = $this->paymentHelper->check_order_is_duplicate_payment($order);
                    if ($is_duplicate_payment['code'] === 1) {
                        // 顯示 Waring 小圖示
                        echo wp_kses_post('&nbsp;<span class="dashicons dashicons-warning" style="color: red;"></span>');
                    }
                }
                break;
        }
    }

    /**
     * 檢查訂單是否重複付款
     */
    public function check_order_is_duplicate_payment($order)
    {
        $is_duplicate_payment = $this->paymentHelper->check_order_is_duplicate_payment($order);

        // 顯示提示訊息
        if ($is_duplicate_payment['code'] === 1) {
            echo '<div><p style="color: red;"><span class="dashicons dashicons-warning"></span><strong>' . esc_html__('Please confirm the order. The system has detected that there may be duplicate payments for orders. (The order has multiple ecpay payment orders or cash on delivery has been selected.)', 'ecpay-ecommerce-for-woocommerce') . '</strong></p>';
            echo '<p style="color: red;"><strong>' . esc_html__('Abnormal ecpay merchant trade no', 'ecpay-ecommerce-for-woocommerce') . ':</strong></p>';

            // 移除空值並重新索引陣列
            $merchant_trade_no_list = array_values(array_filter($is_duplicate_payment['merchant_trade_no'], function ($value) {
                return ! is_null($value) && $value !== '';
            }));

            foreach ($merchant_trade_no_list as $merchant_trade_no) {
                echo '<p style="color: red;">- ' . esc_html($merchant_trade_no) . '</p>';
            }

            echo '<input class="button" type="button" onclick=\'wooecpayDuplicatePaymentComplete(' . absint($order->get_id()) . ', ' . esc_attr(wp_json_encode($merchant_trade_no_list)) . ');\' value="標示已處理" /></div>';
        }
    }

    /**
     * 綠界訂單重複付款提示標示為已處理
     */
    public function ajax_duplicate_payment_complete()
    {

        // 1. 驗證 Nonce
        check_ajax_referer('wooecpay_order_action_nonce', 'security');

        $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

        if (! $order_id || ! current_user_can('edit_shop_order', $order_id)) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
            return;
        }

        if ($order = wc_get_order($order_id)) {
            $result = $this->paymentHelper->update_order_ecpay_orders_payment_status_complete($order_id);

            if (isset($result)) {
                $merchant_trade_no_list = '';
                $raw_list = isset($_POST['merchant_trade_no_list']) && is_array($_POST['merchant_trade_no_list'])
                    ? array_map('sanitize_text_field', wp_unslash($_POST['merchant_trade_no_list']))
                    : [];

                foreach ($raw_list as $merchant_trade_no) {
                    $merchant_trade_no_list .= PHP_EOL . $merchant_trade_no;
                }

                $order->add_order_note(
                    sprintf(
                        /* translators: %s: List of ECPay merchant trade numbers separated by newlines */
                        __('Duplicate payments for ecpay orders are marked as processed.%s', 'ecpay-ecommerce-for-woocommerce'),
                        $merchant_trade_no_list
                    )
                );
            }
        }

        wp_die();
    }

    /**
     * 清理 Log
     */
    public function ajax_clear_ecpay_debug_log()
    {

        // 檢查 nonce 來防止 CSRF 攻擊
        check_ajax_referer('ecpay_clear_log_nonce', 'security');

        // 檢查使用者權限，確保只有管理員可以執行
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
            return;

        } else {

            // 執行清除日誌的操作
            $this->loggerHelper->clear_log();
        }

        wp_die();
    }
}
