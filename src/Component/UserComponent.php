<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\PayPal\Component;

use Exception;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Exception\UserException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Domain\Authentication\Bridge\PasswordServiceBridgeInterface;
use OxidSolutionCatalysts\PayPal\Core\Utils\PayPalAddressResponseToOxidAddress;
use OxidSolutionCatalysts\PayPalApi\Model\Orders\Order;

/**
 * @mixin \OxidEsales\Eshop\Application\Component\UserComponent
 */
class UserComponent extends UserComponent_parent
{
    /**
     * @throws Exception
     */
    public function createPayPalGuestUser(Order $response): void
    {
        $this->setParent(oxNew('Register'));

        $this->setRequestParameterByPayPal('lgn_usr', $response->payer->email_address);
        // Guest users have a blank password
        $password = '';
        $this->setRequestParameterByPayPal('lgn_pwd', $password);
        $this->setRequestParameterByPayPal('lgn_pwd2', $password);

        $invoiceAddress = PayPalAddressResponseToOxidAddress::mapUserInvoiceAddress($response);
        $this->setRequestParameterByPayPal('invadr', $invoiceAddress);

        // registered new user
        $this->createUser();
    }

    /**
     * Sign the customer in via the PayPal-supplied email address, without
     * going through the standard $user->login() / User::onLogin() password
     * path. The express-checkout login is an out-of-band auth event
     * triggered by a server-verified PayPal order — not by a customer
     * supplied password — so it must not pass through the password-check
     * pipeline. Sidestepping that pipeline also closes the path that
     * previously allowed this method to succeed with an empty password
     * by overriding User::onLogin (CVE-XXXX-XXXX, see security bulletin).
     *
     * The lookup is restricted to oxrights = 'user' so that admin
     * accounts cannot be auto-signed-in via a matching email.
     *
     * @param Order $response
     * @return bool
     * @throws UserException
     */
    public function loginPayPalCustomer(Order $response): bool
    {
        $email = (string)$response->payer->email_address;
        if ($email === '') {
            return false;
        }

        $shopId = Registry::getConfig()->getShopId();
        $userId = (string)DatabaseProvider::getDb()->getOne(
            "SELECT OXID FROM oxuser
             WHERE oxusername = :oxusername
               AND oxrights   = 'user'
               AND oxshopid   = :oxshopid",
            [
                ':oxusername' => $email,
                ':oxshopid'   => $shopId,
            ]
        );
        if ($userId === '') {
            return false;
        }

        $user = oxNew(User::class);
        if (!$user->load($userId)) {
            return false;
        }

        Registry::getSession()->setVariable('usr', $user->getId());
        $this->bindSessionLoginToken($user);
        $this->setUser($user);
        $this->setLoginStatus(USER_LOGIN_SUCCESS);

        return true;
    }

    /**
     * Binds the session to the user's current password hash, as the shop does for its own
     * logins (User::login(), UserComponent::createUser()). Without this token a strict
     * session check (e.g. the "strict mode" of the OXID security module) treats the
     * session as unverifiable and logs the customer out on the next request; with it,
     * a later password change ends this session like any other.
     */
    protected function bindSessionLoginToken(User $user): void
    {
        // OXID 7.6+: core API, token format sha256 of the password hash
        if (method_exists($user, 'setSessionLoginToken')) {
            $user->setSessionLoginToken();
            return;
        }

        // OXID 7.2 - 7.5: token format of UserComponent::createUser(); older shops ignore it
        $passwordService = ContainerFactory::getInstance()
            ->getContainer()
            ->get(PasswordServiceBridgeInterface::class);
        Registry::getSession()->setVariable(
            'login-token',
            $passwordService->hash((string)$user->getFieldData('oxpassword'))
        );
    }

    /**
     * @param string $paramName
     * @param mixed $paramValue
     */
    protected function setRequestParameterByPayPal(string $paramName, $paramValue): void
    {
        $_POST[$paramName] = $paramValue;
    }
}
