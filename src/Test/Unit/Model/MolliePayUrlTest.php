<?php

/**
 * @package FalconMedia_AgenticCheckoutMollie
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckoutMollie\Test\Unit\Model;

use FalconMedia\AgenticCheckoutMollie\Model\MolliePayUrl;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Url;
use Magento\Framework\UrlFactory;
use Magento\Sales\Model\Order;
use Mollie\Payment\Api\Data\PaymentTokenInterface;
use Mollie\Payment\Api\PaymentTokenRepositoryInterface;
use Mollie\Payment\Service\PaymentToken\Generate;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MolliePayUrlTest extends TestCase
{
    private const REDIRECT = 'https://shop.example/mollie/checkout/redirect/paymentToken/abc123/';
    private const BASE = 'https://shop.example/';

    public function testCreatesTokenAndReturnsFrontendRedirectUrl(): void
    {
        $generate = $this->createMock(Generate::class);
        $generate->expects($this->once())->method('forOrder');
        $repository = $this->createMock(PaymentTokenRepositoryInterface::class);
        $repository->method('getByOrder')->willReturnOnConsecutiveCalls(null, $this->token('abc123'));

        $url = $this->url();
        $url->expects($this->once())->method('setScope')->with(4)->willReturnSelf();
        $url->expects($this->once())->method('getUrl')
            ->with('mollie/checkout/redirect', ['paymentToken' => 'abc123', '_secure' => true])
            ->willReturn(self::REDIRECT);

        $this->assertSame(self::REDIRECT, $this->provider($generate, $repository, $url)->getPayUrl($this->order()));
    }

    public function testExistingTokenIsReused(): void
    {
        $generate = $this->createMock(Generate::class);
        $generate->expects($this->never())->method('forOrder');
        $repository = $this->createMock(PaymentTokenRepositoryInterface::class);
        $repository->method('getByOrder')->willReturn($this->token('abc123'));
        $url = $this->url();
        $url->method('getUrl')->willReturn(self::REDIRECT);

        $this->assertSame(self::REDIRECT, $this->provider($generate, $repository, $url)->getPayUrl($this->order()));
    }

    public function testConcurrentCreationReadsTheWinningToken(): void
    {
        $generate = $this->createMock(Generate::class);
        $generate->method('forOrder')->willThrowException(new CouldNotSaveException(__('duplicate')));
        $repository = $this->createMock(PaymentTokenRepositoryInterface::class);
        $repository->method('getByOrder')->willReturnOnConsecutiveCalls(null, $this->token('abc123'));
        $url = $this->url();
        $url->expects($this->once())->method('getUrl')
            ->with('mollie/checkout/redirect', ['paymentToken' => 'abc123', '_secure' => true])
            ->willReturn(self::REDIRECT);

        $this->assertSame(self::REDIRECT, $this->provider($generate, $repository, $url)->getPayUrl($this->order()));
    }

    public function testFailedCreationWithoutTokenRethrows(): void
    {
        $generate = $this->createMock(Generate::class);
        $generate->method('forOrder')->willThrowException(new CouldNotSaveException(__('db down')));
        $repository = $this->createMock(PaymentTokenRepositoryInterface::class);
        $repository->method('getByOrder')->willReturn(null);

        $this->expectException(CouldNotSaveException::class);
        $this->provider($generate, $repository, $this->url())->getPayUrl($this->order());
    }

    /**
     * @dataProvider closedOrders
     */
    public function testNonPayableOrderGetsTheStoreUrlAndNoToken(string $state, float $invoiced): void
    {
        $generate = $this->createMock(Generate::class);
        $generate->expects($this->never())->method('forOrder');
        $repository = $this->createMock(PaymentTokenRepositoryInterface::class);
        $repository->expects($this->never())->method('getByOrder');
        $url = $this->url();
        $url->method('getBaseUrl')->willReturn(self::BASE);
        $url->expects($this->never())->method('getUrl');

        $this->assertSame(
            self::BASE,
            $this->provider($generate, $repository, $url)->getPayUrl($this->order($state, $invoiced))
        );
    }

    public static function closedOrders(): array
    {
        return [
            'processing' => [Order::STATE_PROCESSING, 0.0],
            'canceled' => [Order::STATE_CANCELED, 0.0],
            'complete' => [Order::STATE_COMPLETE, 10.0],
            'pending but invoiced' => [Order::STATE_PENDING_PAYMENT, 10.0],
        ];
    }

    public function testUnsavedOrderIsRejected(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(null);

        $this->expectException(LocalizedException::class);
        $this->provider(
            $this->createMock(Generate::class),
            $this->createMock(PaymentTokenRepositoryInterface::class),
            $this->url()
        )->getPayUrl($order);
    }

    public function testDiRegistersProviderForEveryListedMethod(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/di.xml');
        $items = $xml->xpath('//argument[@name="providers"]/item');

        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertStringStartsWith('mollie_methods_', (string)$item['name']);
            $this->assertSame(MolliePayUrl::class, (string)$item);
        }
        $this->assertNotContains('mollie_methods_paymentlink', array_map(fn ($i) => (string)$i['name'], $items));
    }

    private function provider(
        Generate $generate,
        PaymentTokenRepositoryInterface $repository,
        MockObject $url
    ): MolliePayUrl {
        $factory = $this->createMock(UrlFactory::class);
        $factory->method('create')->willReturn($url);

        return new MolliePayUrl($generate, $repository, $factory);
    }

    private function url(): MockObject
    {
        $url = $this->createMock(Url::class);
        $url->method('setScope')->willReturnSelf();

        return $url;
    }

    private function token(string $value): PaymentTokenInterface
    {
        $token = $this->createMock(PaymentTokenInterface::class);
        $token->method('getToken')->willReturn($value);

        return $token;
    }

    private function order(string $state = Order::STATE_PENDING_PAYMENT, float $invoiced = 0.0): Order
    {
        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(7);
        $order->method('getStoreId')->willReturn(4);
        $order->method('getState')->willReturn($state);
        $order->method('getTotalInvoiced')->willReturn($invoiced);

        return $order;
    }
}
