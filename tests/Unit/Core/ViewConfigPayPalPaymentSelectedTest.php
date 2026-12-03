<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\PayPal\Tests\Unit\Core;

use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\ViewConfig;
use PHPUnit\Framework\TestCase;

/**
 * On the order page the PayPal JS SDK is only loaded for a payment of this module: another module's
 * PayPal (e.g. PayPal via Adyen) loads its own SDK there, and two SDKs destroy each other's components.
 */
final class ViewConfigPayPalPaymentSelectedTest extends TestCase
{
    private ?string $originalPaymentId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $paymentId = Registry::getSession()->getBasket()->getPaymentId();
        $this->originalPaymentId = is_string($paymentId) ? $paymentId : null;
    }

    protected function tearDown(): void
    {
        Registry::getSession()->getBasket()->setPayment($this->originalPaymentId);
        parent::tearDown();
    }

    /**
     * @dataProvider paymentProvider
     */
    public function testIsPayPalPaymentSelected(?string $paymentId, bool $expected): void
    {
        Registry::getSession()->getBasket()->setPayment($paymentId);

        $this->assertSame($expected, oxNew(ViewConfig::class)->isPayPalPaymentSelected());
    }

    public function paymentProvider(): array
    {
        return [
            'PayPal of this module' => ['oscpaypal', true],
            'card (ACDC) of this module' => ['oscpaypal_acdc', true],
            'PayPal via Adyen' => ['oscadyenpaypal', false],
            'other payment' => ['oxidinvoice', false],
            'no payment' => [null, false],
        ];
    }
}
