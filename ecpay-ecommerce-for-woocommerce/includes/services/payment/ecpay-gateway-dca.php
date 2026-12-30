<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Wooecpay_Gateway_Dca extends Wooecpay_Gateway_Base
{
    protected $payment_type;
    protected $min_amount;
    protected $ecpay_dca_payment;
    protected $ecpay_dca_options;

    public function __construct()
    {
        $this->id                   = 'Wooecpay_Gateway_Dca';
        $this->payment_type         = 'Credit';
        $this->icon                 = plugins_url('images/icon.png', dirname(dirname( __FILE__ )));
        $this->has_fields           = true;
        $this->method_title         = __('ECPay DCA', 'ecpay-ecommerce-for-woocommerce');
        $this->method_description   = '使用綠界定期定額付款';

        $this->title                = __('ECPay DCA', 'ecpay-ecommerce-for-woocommerce');
        $this->description          = $this->get_option('description');
        $this->enabled              = $this->get_option('enabled');
        $this->min_amount           = (int) $this->get_option('min_amount', 0);
        $this->max_amount           = (int) $this->get_option('max_amount', 0);

        $this->form_fields          = include WOOECPAY_PLUGIN_INCLUDE_DIR . '/config/payment/settings-gateway-dca.php' ;

        // 預設情定額付款方式
        $this->ecpay_dca_payment = $this->get_ecpay_dca_payment();
        $this->ecpay_dca_options = get_option('woocommerce_ecpay_dca',
            array(
                array(
                    'periodType' => $this->get_option('periodType'),
                    'frequency'  => $this->get_option('frequency'),
                    'execTimes'  => $this->get_option('execTimes'),
                ),
            )
        );

        $this->init_settings();

        parent::__construct();

        add_action('admin_enqueue_scripts' , array($this, 'wooecpay_register_scripts'));
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
    }

    public function process_admin_options()
    {
        $validateResult = $this->validate_dca_fields();
        if (!$validateResult) {
            return false;
        }

        $this->save_dca_details();
        parent::process_admin_options();
    }

    /**
     * 前台 - 顯示定期定額付款選項
     */
    public function is_available()
    {
        if ('yes' == $this->enabled && WC()->cart) {
            $total = $this->get_order_total();
            if ($total > 0) {
                if ($this->min_amount > 0 && $total < $this->min_amount) {
                    return false;
                }
                if ($this->max_amount > 0 && $total > $this->max_amount) {
                    return false;
                }
            }

            // 未設定定期定額選項時，不開放此付款方式
            if (function_exists('is_checkout') && is_checkout()) {
                if (has_block('woocommerce/checkout')) {
                    // 新版 WooCommerce Blocks
                    $dca_settings = get_option('woocommerce_Wooecpay_Gateway_Dca_settings', []);
                    if (!isset($dca_settings['dca_periodType']) || !isset($dca_settings['dca_frequency']) || !isset($dca_settings['dca_execTimes'])) {
                        return false;
                    }
                }
                else {
                    // 舊版傳統結帳
                    if (count(get_option('woocommerce_ecpay_dca', [])) == 0) {
                        return false;
                    }
                }
            }
            
        }

        return parent::is_available();
    }

    /**
     * 前台 - 顯示定期定額付款方式select
     */
    public function payment_fields()
    {
        parent::payment_fields();
        $total = $this->get_order_total();

        if (is_checkout() && !is_wc_endpoint_url('order-pay') ) {
            $data = array(
                'ecpay_dca_options'  => get_option('woocommerce_ecpay_dca', []),
                'cart_total' => $total
            );
            $allowed_html = [
                'select' => ['id' => true, 'name' => true],
                'option' => ['value' => true],
                'div'    => ['id' => true],
                'hr'     => ['style' => true],
                'p'      => ['style' => true],
                'strong' => [],
            ];
            echo wp_kses($this->show_ecpay_dca_payment_fields($data), $allowed_html);
        }
    }

    /**
     * 前台 - 結帳定期定額付款選項 (舊版)
     *
     * @param  array $data
     * @return string
     */
    public function show_ecpay_dca_payment_fields($data)
    {
        // 宣告變數
        $ecpay_dca_options  = $data['ecpay_dca_options'];
        $cart_total = $data['cart_total'];
        $periodTypeMethod = [
            'Y' => ' ' . __('year', 'ecpay-ecommerce-for-woocommerce'),
            'M' => ' ' . __('month', 'ecpay-ecommerce-for-woocommerce'),
            'D' => ' ' . __('day', 'ecpay-ecommerce-for-woocommerce')
        ];

        // Html
        $szHtml  = '';
        $szHtml .= '<select id="ecpay_dca_payment" name="ecpay_dca_payment">';

        // 避免初始預設欄位為空
        if (count($ecpay_dca_options) > 0) {
            foreach ($ecpay_dca_options as $dca_option) {
                $option = sprintf(
                    /* translators: 1: Cart total amount, 2: Billing frequency, 3: Period unit (year/month/day), 4: Maximum number of executions */
                    __('NT$ %1$d / %2$s %3$s, up to a maximun of %4$s', 'ecpay-ecommerce-for-woocommerce'),
                    $cart_total,
                    $dca_option['frequency'],
                    $periodTypeMethod[$dca_option['periodType']],
                    $dca_option['execTimes']
                );
                $szHtml .= $this->generate_option($dca_option['periodType'] . '_' . $dca_option['frequency'] . '_' . $dca_option['execTimes'], $option);
            }
        }
        
        $szHtml .= '</select>';

        $szHtml .= '<div id="ecpay_dca_show"></div>';
        $szHtml .= '<hr style="margin: 12px 0px;background-color: #eeeeee;">';
        $szHtml .= '<p style="font-size: 0.8em;color: #c9302c;">';
        $szHtml .= '你將使用<strong>綠界科技定期定額信用卡付款</strong>，請留意你所購買的商品為<strong>非單次扣款</strong>商品。';
        $szHtml .= '</p>';

        return $szHtml;
    }

    /**
     * 前台 - 整理定期定額付款選項option格式 (舊版)
     *
     * @param  string $value
     * @param  string $data
     * @return string $szHtml
     */
    private function generate_option($value, $data)
    {
        $szHtml  = '';
        $szHtml .= '<option value="' . esc_attr($value) . '">';
        $szHtml .=      esc_html($data);
        $szHtml .= '</option>';

        return $szHtml;
    }

    /**
     * 後台 - 載入定期定額JS後產生後台設定表格 (舊版)
     *
     * @return string
     */
    public function generate_ecpay_dca_html()
    {
        ob_start();

        // 指定到 settings-gateway-dca.php 的欄位 type(ecpay_dca)
        $data = array(
            'ecpay_dca_options' => $this->ecpay_dca_options
        );
        $this->show_ecpay_dca_table($data);

        return ob_get_clean();
    }

    /**
     * 後台 - 載入js
     *
     * @return void
     */
    public function wooecpay_register_scripts()
    {
        wp_register_script(
            'wooecpay_dca',
            WOOECPAY_PLUGIN_URL . 'public/js/wooecpay-dca.js',
            array(),
            '1.0.0',
            true
        );
        wp_enqueue_script('wooecpay_dca');
    }

    /**
     * 後台 - 定期定額設定頁表格
     *
     * @param  array $data
     * @return void
     */
    public function show_ecpay_dca_table($data)
    {
        // 宣告參數
        $options = $data['ecpay_dca_options'];
        ?>
        <!-- Html -->
        <tr valign="top">
            <th scope="row" class="titledesc"><?php esc_html_e('ECPay Paid Automatically Details', 'ecpay-ecommerce-for-woocommerce'); ?></th>
            <td class="forminp" id="ecpay_dca">
                <table class="widefat wc_input_table sortable" cellspacing="0" style="width: 600px;">
                    <thead>
                        <tr>
                            <th class="sort">&nbsp;</th>
                            <th><?php esc_html_e('Peroid Type', 'ecpay-ecommerce-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Frequency', 'ecpay-ecommerce-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Execute Times', 'ecpay-ecommerce-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody class="accounts">
                        <?php
                            if (
                                sizeof($options) === 1
                                && $options[0]["periodType"] === ''
                                && $options[0]["frequency"] === ''
                                && $options[0]["execTimes"] === ''
                            ) {
                                // 初始預設定期定額方式
                                $options = [
                                    [
                                        'periodType' => "Y",
                                        'frequency' => "1",
                                        'execTimes' => "6",
                                    ],
                                    [
                                        'periodType' => "M",
                                        'frequency' => "1",
                                        'execTimes' => "12",
                                    ],
                                ];
                            }

                            $i = -1;
                            if ( is_array($options) ) {
                                foreach ( $options as $option ) {
                                    $i++;
                                    echo '<tr class="account">
                                        <td class="sort"></td>
                                        <td><input type="text" class="fieldPeriodType" value="' . esc_attr($option['periodType']) . '" name="periodType[' . absint($i) . ']" maxlength="1" required /></td>
                                        <td><input type="number" class="fieldFrequency" value="' . esc_attr($option['frequency']) . '" name="frequency[' . absint($i) . ']"  min="1" max="365" required /></td>
                                        <td><input type="number" class="fieldExecTimes" value="' . esc_attr($option['execTimes']) . '" name="execTimes[' . absint($i) . ']"  min="2" max="999" required /></td>
                                    </tr>';
                                }
                            }
                        ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4">
                                <a href="#" class="add button"><?php esc_html_e('add', 'ecpay-ecommerce-for-woocommerce'); ?></a>
                                <a href="#" class="remove_rows button"><?php esc_html_e('remove', 'ecpay-ecommerce-for-woocommerce'); ?></a>
                            </th>
                        </tr>
                    </tfoot>
                </table>
                <p class="description"><?php esc_html_e('Don\'t forget to save modify', 'ecpay-ecommerce-for-woocommerce'); ?></p>
                <p id="fieldsNotification" style="display: none;">
                    <?php esc_html_e('ECPay paid automatically details has been repeatedly, please confirm again', 'ecpay-ecommerce-for-woocommerce'); ?>
                </p>
            </td>
        </tr>
        <?php
    }

    /**
     * 後台 - 儲存定期定額設定
     *
     * @return void
     */
    public function save_dca_details()
    {
        $ecpayDcaOptions = array();

        if (isset($_POST['periodType']) && is_array($_POST['periodType'])) {
            $periodTypes = array_map('sanitize_text_field', wp_unslash($_POST['periodType']));
            $frequencys  = isset($_POST['frequency']) && is_array($_POST['frequency'])
                ? array_map('sanitize_text_field', wp_unslash($_POST['frequency']))
                : [];
            $execTimes   = isset($_POST['execTimes']) && is_array($_POST['execTimes'])
                ? array_map('sanitize_text_field', wp_unslash($_POST['execTimes']))
                : [];

            foreach ($periodTypes as $i => $name) {
                if (!isset($periodTypes[$i])) {
                    continue;
                }

                $ecpayDcaOptions[] = array(
                    'periodType' => $periodTypes[$i],
                    'frequency'  => isset($frequencys[$i]) ? $frequencys[$i] : '',
                    'execTimes'  => isset($execTimes[$i]) ? $execTimes[$i] : '',
                );
            }

            update_option('woocommerce_ecpay_dca', $ecpayDcaOptions);
        }
    }

    public function validate_dca_fields() {
        $errorMsg = "";
        $period_type = isset($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_periodType'])
            ? sanitize_text_field(wp_unslash($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_periodType']))
            : '';
        $frequency = isset($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_frequency'])
            ? (int) sanitize_text_field(wp_unslash($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_frequency']))
            : 0;
        $exec_times = isset($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_execTimes'])
            ? (int) sanitize_text_field(wp_unslash($_POST['woocommerce_Wooecpay_Gateway_Dca_dca_execTimes']))
            : 0;

        switch ($period_type) {
            case 'Y':
                if ($frequency !== 1) {
                    $errorMsg .= __('When the periodType field is set to year, the execution frequency field can only be set to 1.', 'ecpay-ecommerce-for-woocommerce');
                }
                if ($exec_times < 1 || $exec_times > 9) {
                    $errorMsg .= __('When the periodType field is set to year, The execTimes field can only be between 1 and 9.', 'ecpay-ecommerce-for-woocommerce');
                }
                break;
            case 'M':
                if ($frequency < 1 || $frequency > 12) {
                    $errorMsg .= __('When the periodType field is set to month, The frequency field can only be between 1 and 12.', 'ecpay-ecommerce-for-woocommerce');
                }
                if ($exec_times < 1 || $exec_times > 99) {
                    $errorMsg .= __('When the periodType field is set to month, The execTimes field can only be between 1 and 99.', 'ecpay-ecommerce-for-woocommerce');
                }
                break;
            case 'D':
                if ($frequency < 1 || $frequency > 365) {
                    $errorMsg .= __('When the periodType field is set to day, The frequency field can only be between 1 and 365.', 'ecpay-ecommerce-for-woocommerce');
                }
                if ($exec_times < 1 || $exec_times > 999) {
                    $errorMsg .= __('When the periodType field is set to day, The execTimes field can only be between 1 and 999.', 'ecpay-ecommerce-for-woocommerce');
                }
                break;
        }

        if ($errorMsg != "") {
            WC_Admin_Settings::add_error($errorMsg);
            return false;
        }

        return true;
    }

    /**
     * 整理定期定額參數成 Array
     *
     * @return array
     */
    public function get_ecpay_dca_payment()
    {
        $ecpayDcaOptions = get_option('woocommerce_ecpay_dca');
        $dcaPaymentList = [];
        if (is_array($ecpayDcaOptions)) {
            foreach ($ecpayDcaOptions as $option) {
                array_push($dcaPaymentList, $option['periodType'] . '_' . $option['frequency'] . '_' . $option['execTimes']);
            }
        }

        return $dcaPaymentList;
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        if (!isset($_POST['ecpay_dca_payment'])) {
            
            // 新版 Woocommerce Block
            $dca_settings = get_option('woocommerce_Wooecpay_Gateway_Dca_settings', []);
            
            if (
                count($dca_settings) > 0 &&
                isset($dca_settings['dca_periodType']) &&
                isset($dca_settings['dca_frequency']) &&
                isset($dca_settings['dca_execTimes'])
            ) {
                $order->update_meta_data('_ecpay_payment_dca_periodtype', $dca_settings['dca_periodType']);
                $order->update_meta_data('_ecpay_payment_dca_frequency', $dca_settings['dca_frequency']);
                $order->update_meta_data('_ecpay_payment_dca_exectimes', $dca_settings['dca_execTimes']);
            }
        }
        else {
            $ecpay_dca_payment = sanitize_text_field(wp_unslash($_POST['ecpay_dca_payment']));

            // 整理定期定額參數
            $dcaSettingsTmp = [];
            $dca_settings = get_option('woocommerce_ecpay_dca', []);
            foreach ($dca_settings as $key => $value) {
                $dcaSettingsTmp[$key] = $value['periodType'] . '_' . $value['frequency'] . '_' . $value['execTimes'];
            }

            // 驗證定期定額參數是否為後台啟用的項目
            if (!in_array($ecpay_dca_payment, $dcaSettingsTmp, true)) {
                wc_add_notice(__('Invalid DCA option. Please choose a different one.', 'ecpay-ecommerce-for-woocommerce'), 'error');
                return [
                    'result' => 'failure',
                ];
            }

            // 舊版傳統結帳
            $order->update_meta_data('_ecpay_payment_dca', $ecpay_dca_payment);
        }
        
        $order->add_order_note(__('Pay via ECPay DCA', 'ecpay-ecommerce-for-woocommerce'));
        $order->save();

        return array(
            'result' => 'success',
            'redirect' => $order->get_checkout_payment_url(true)
        );
    }
}