<?php

namespace Mobbex\Webpay\Model;

/**
 * Class CustomConfigProvider
 * @package Mobbex\Webpay\Model
 */
class CustomConfigProvider implements \Magento\Checkout\Model\ConfigProviderInterface
{
    /** @var \Mobbex\Webpay\Helper\Sdk */
    public $sdk;

    /** @var \Mobbex\Webpay\Helper\Config */
    public $config;

    /** @var \Mobbex\Webpay\Helper\Quote */
    public $quoteHelper;

    /** @var \Mobbex\Webpay\Helper\Logger */
    public $logger;

    public function __construct(
        \Mobbex\Webpay\Helper\Sdk $sdk,
        \Mobbex\Webpay\Helper\Config $config,
        \Mobbex\Webpay\Helper\Quote $quoteHelper,
        \Mobbex\Webpay\Helper\Logger $logger
    ) {
        $this->sdk    = $sdk;
        $this->config = $config;
        $this->quoteHelper = $quoteHelper;
        $this->logger = $logger;

        //Init mobbex php plugins sdk
        $this->sdk->init();
    }

    /**
     * @return array
     */
    public function getConfig()
    {
        $defaultMethod = [
            'subgroup'        => '',
            'subgroup_title'  => $this->config->get('checkout_title'),
            'subgroup_logo'   => 'https://res.mobbex.com/images/sources/mobbex.png',
        ];

        // Only create checkout if wallet or payment_methods are active
        if ($this->config->get('wallet') || $this->config->get('payment_methods') || $this->config->get('transparent')) {
            try {
                $checkoutData = $this->quoteHelper->getCheckout(true);
            } catch (\Exception $e) {
                $this->logger->log('error', 'CustomConfigProvider > getConfig | ' . $e->getMessage(), isset($e->data) ? $e->data : []);
            }
        }

        $config = [
            'payment' => [
                'sugapay' => [
                    'quoteId'           => $this->quoteHelper->checkoutSession->getQuote()->getId(),
                    'checkoutId'        => isset($checkoutData['id']) ? $checkoutData['id'] : null,
                    'intentToken'       => isset($checkoutData['intent']['token']) ? $checkoutData['intent']['token'] : null,
                    'wallet'            => isset($checkoutData['wallet']) ? $checkoutData['wallet'] : [],
                    'paymentMethods'    => isset($checkoutData['paymentMethods']) ? $checkoutData['paymentMethods'] : [$defaultMethod],
                    'embed'             => $this->config->get('embed'),
                    'offsite'           => $this->config->get('offsite') === '1', 
                    'transparent'       => $this->config->get('transparent') === '1',
                    'transparent_logo'  => $this->config->get('transparent_logo'),
                    'banner'            => $this->config->get('checkout_banner'),
                    'color'             => $this->config->get('color'),
                    'background'        => $this->config->get('background'),
                    'show_method_icons' => $this->config->get('show_method_icons'),
                    'method_icon'       => $this->config->get('method_icon'),
                    'embedLib'          => \Mobbex\Api::getBaseUrl() . '/p/embed/1.2.0/lib.js',
                ],
            ],
        ];

        $this->allowApiHostInCsp();

        //Log data in debug mode
        $this->logger->log('debug', 'CustomConfigProvider > getConfig', $config);

        return $config;
    }

    /**
     * Allow the API host set in MOBBEX_API_URL (QA environments) in the checkout CSP.
     *
     * Production hosts are already in etc/csp_whitelist.xml, so nothing is added when the variable is not set.
     * Magento_Csp is loaded through the object manager because it is optional (absent before 2.3.5, or disabled).
     */
    private function allowApiHostInCsp()
    {
        $host = \Mobbex\Api::getBaseUrl();

        if ($host === \Mobbex\Api::DEFAULT_BASE_URL || !class_exists(\Magento\Csp\Model\Collector\DynamicCollector::class))
            return;

        $collector = \Magento\Framework\App\ObjectManager::getInstance()->get(\Magento\Csp\Model\Collector\DynamicCollector::class);

        foreach (['script-src', 'connect-src', 'frame-src'] as $directive)
            $collector->add(new \Magento\Csp\Model\Policy\FetchPolicy($directive, false, [$host]));
    }
}
