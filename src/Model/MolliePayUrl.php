<?php

/**
 * @package FalconMedia_AgenticCheckoutMollie
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckoutMollie\Model;

use FalconMedia\AgenticCheckout\Api\PayUrlProviderInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Api\Data\PaymentTokenInterface;
use Mollie\Payment\Api\PaymentTokenRepositoryInterface;
use Mollie\Payment\Service\PaymentToken\Generate;

/**
 * Returns the Mollie redirect URL of an order that is still waiting for payment.
 *
 * The URL carries a payment token. Mollie's redirect controller starts the Mollie transaction when the buyer opens
 * it and forwards to the hosted checkout, so placing the order needs no Mollie API call. Payment status returns
 * through the Mollie webhook and the return controller of the Mollie module. An existing token of the order is
 * reused, so repeated calls (for example one per webhook event) return the same URL. Once the order is paid or no
 * longer open, the store home page is returned instead, so a finished order exposes no payment link.
 */
class MolliePayUrl implements PayUrlProviderInterface
{
    private const PAYABLE_STATES = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT];

    /**
     * Initializes dependencies.
     *
     * @param Generate $paymentToken
     * @param PaymentTokenRepositoryInterface $tokens
     * @param UrlFactory $urlFactory
     */
    public function __construct(
        private readonly Generate $paymentToken,
        private readonly PaymentTokenRepositoryInterface $tokens,
        private readonly UrlFactory $urlFactory
    ) {
    }

    /**
     * Returns the Mollie redirect URL while the order awaits payment, otherwise the store home page.
     *
     * @param OrderInterface $order
     * @return string
     * @throws LocalizedException
     */
    public function getPayUrl(OrderInterface $order): string
    {
        if (!$order instanceof Order || !$order->getEntityId()) {
            throw new LocalizedException(__('The order must be saved before a payment URL can be created.'));
        }
        $url = $this->urlFactory->create()->setScope((int)$order->getStoreId());
        if (!$this->isAwaitingPayment($order)) {
            return $url->getBaseUrl();
        }

        return $url->getUrl('mollie/checkout/redirect', [
            'paymentToken' => $this->token($order)->getToken(),
            '_secure' => true,
        ]);
    }

    /**
     * Whether the order is open and nothing has been invoiced yet.
     *
     * @param Order $order
     * @return bool
     */
    private function isAwaitingPayment(Order $order): bool
    {
        return in_array((string)$order->getState(), self::PAYABLE_STATES, true)
            && (float)$order->getTotalInvoiced() === 0.0;
    }

    /**
     * Returns the existing token or creates one.
     *
     * A failed save (for example a concurrent request that created the token first) is resolved by reading again.
     *
     * @param Order $order
     * @return PaymentTokenInterface
     * @throws LocalizedException
     */
    private function token(Order $order): PaymentTokenInterface
    {
        $existing = $this->tokens->getByOrder($order);
        if ($existing !== null) {
            return $existing;
        }
        try {
            $this->paymentToken->forOrder($order);
        } catch (LocalizedException $exception) {
            $existing = $this->tokens->getByOrder($order);
            if ($existing === null) {
                throw $exception;
            }

            return $existing;
        }

        return $this->tokens->getByOrder($order) ?? throw new LocalizedException(
            __('The payment token of the order could not be created.')
        );
    }
}
