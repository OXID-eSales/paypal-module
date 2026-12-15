<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\PayPal\Tests\Integration\Component;

use OxidEsales\Eshop\Application\Component\UserComponent;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Registry;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The sign-in by e-mail must leave a session login token the shop can verify,
 * otherwise a strict session check logs the customer out on the next request.
 */
class SessionLoginTokenTest extends TestCase
{
    private const USER_ID = '_testsessiontokenuser';

    protected function setUp(): void
    {
        parent::setUp();
        $user = oxNew(User::class);
        $user->setId(self::USER_ID);
        $user->assign([
            'oxusername' => 'session-token-test@example.com',
            'oxrights' => 'user',
            'oxactive' => 1,
            'oxshopid' => Registry::getConfig()->getShopId(),
        ]);
        $user->setPassword('initial-password');
        $user->save();
    }

    protected function tearDown(): void
    {
        $session = Registry::getSession();
        $session->deleteVariable('usr');
        $session->deleteVariable('login-token');
        oxNew(User::class)->delete(self::USER_ID);
        parent::tearDown();
    }

    public function testBoundSessionIsAcceptedByTheShop(): void
    {
        $this->signIn();

        $this->assertNotSame('', (string)Registry::getSession()->getVariable('login-token'));
        $this->assertTrue(oxNew(User::class)->loadActiveUser());
    }

    public function testPasswordChangeEndsTheBoundSession(): void
    {
        $this->signIn();

        $user = oxNew(User::class);
        $user->load(self::USER_ID);
        $user->setPassword('changed-password');
        $user->save();

        $this->assertFalse(oxNew(User::class)->loadActiveUser());
        $this->assertNull(Registry::getSession()->getVariable('usr'));
    }

    /**
     * What the sign-in by e-mail does with the session
     */
    private function signIn(): void
    {
        $user = oxNew(User::class);
        $user->load(self::USER_ID);
        Registry::getSession()->setVariable('usr', $user->getId());

        $component = oxNew(UserComponent::class);
        $method = new ReflectionMethod($component, 'bindSessionLoginToken');
        $method->setAccessible(true);
        $method->invoke($component, $user);
    }
}
