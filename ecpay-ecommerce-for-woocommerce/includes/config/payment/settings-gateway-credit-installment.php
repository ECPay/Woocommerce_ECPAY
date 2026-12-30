<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'enabled' => [
        'title' => __('Enable/Disable', 'ecpay-ecommerce-for-woocommerce'),
        /* translators: %s: Gateway method title */
        'label' => sprintf(__('Enable %s', 'ecpay-ecommerce-for-woocommerce'), $this->method_title),
        'type' => 'checkbox',
        'default' => 'no',
    ],
    'description' => [
        'title' => __('Description', 'ecpay-ecommerce-for-woocommerce'),
        'type' => 'text',
        'default' => $this->order_button_text,
        'desc_tip' => true,
        'description' => __('This controls the description which the user sees during checkout.', 'ecpay-ecommerce-for-woocommerce'),
    ],
    'min_amount' => [
        'title' => __('A minimum order amount', 'ecpay-ecommerce-for-woocommerce'),
        'type' => 'number',
        'default' => 0,
        'placeholder' => 0,
        'description' => __('0 to disable minimum amount limit.', 'ecpay-ecommerce-for-woocommerce'),
        'custom_attributes' => [
            'min' => 0,
            'step' => 1
        ]
    ],
    'number_of_periods' => [
        'title' => __('Enable number of periods', 'ecpay-ecommerce-for-woocommerce'),
        'type' => 'multiselect',
        'class' => 'wc-enhanced-select',
        'css' => 'width: 400px;',
        'default' => '',
        'description' => '',
        'options' => [
            /* translators: %d: Number of installment periods */
            3   => sprintf(__('%d Periods', 'ecpay-ecommerce-for-woocommerce'), 3),
            /* translators: %d: Number of installment periods */
            6   => sprintf(__('%d Periods', 'ecpay-ecommerce-for-woocommerce'), 6),
            /* translators: %d: Number of installment periods */
            12  => sprintf(__('%d Periods', 'ecpay-ecommerce-for-woocommerce'), 12),
            /* translators: %d: Number of installment periods */
            18  => sprintf(__('%d Periods', 'ecpay-ecommerce-for-woocommerce'), 18),
            /* translators: %d: Number of installment periods */
            24  => sprintf(__('%d Periods', 'ecpay-ecommerce-for-woocommerce'), 24),
            30  => __('圓夢計畫', 'ecpay-ecommerce-for-woocommerce'),
        ],
        'desc_tip' => true,
        'custom_attributes' => [
            'data-placeholder' => _x('Number of periods', 'Gateway setting', 'ecpay-ecommerce-for-woocommerce'),
        ],
    ]
];