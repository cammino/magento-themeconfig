<?php

/**
 * B2B: adiciona ao carrinho o produto que o cliente tentou comprar deslogado.
 * Chamado logo após o login/cadastro (ver Cammino_Themeconfig_Model_Observer::redirectToPendingB2bProduct),
 * em um request separado para que o carrinho do cliente já esteja carregado corretamente na sessão.
 */
class Cammino_Themeconfig_B2bcartController extends Mage_Core_Controller_Front_Action
{
    // Tempo (s) que o produto fica aguardando o login para ser adicionado ao carrinho
    const PENDING_PRODUCT_LIFETIME = 3600;

    public function addAction()
    {
        $customerSession = Mage::getSingleton('customer/session');

        if (!$customerSession->isLoggedIn()) {
            $this->_redirect('customer/account/login');
            return;
        }

        $pending = $customerSession->getThemeconfigB2bPendingProduct();
        $customerSession->unsThemeconfigB2bPendingProduct();

        if (empty($pending)
            || (time() - $pending['time']) > self::PENDING_PRODUCT_LIFETIME
            || !$this->_canCustomerGroupBuy($customerSession->getCustomerGroupId())) {
            $this->_redirectAfterAdd($pending);
            return;
        }

        $checkoutSession = Mage::getSingleton('checkout/session');
        $store = Mage::app()->getStore();

        $product = Mage::getModel('catalog/product')
            ->setStoreId($store->getId())
            ->load($pending['product_id']);

        if (!$product->getId()
            || !in_array($store->getWebsiteId(), $product->getWebsiteIds())
            || !$product->isVisibleInSiteVisibility()
            || !$product->isSaleable()) {
            $this->_redirectAfterAdd($pending);
            return;
        }

        // Produtos que precisam de opções (configurável, bundle, opções obrigatórias): leva para a página do produto
        if ($product->isComposite() || $product->getTypeInstance(true)->hasRequiredOptions($product)) {
            $checkoutSession->addNotice(Mage::helper('checkout')->__('Please specify the product\'s option(s).'));
            $this->_redirectUrl($product->getProductUrl());
            return;
        }

        try {
            $cart = Mage::getSingleton('checkout/cart');
            $cart->addProduct($product, array('qty' => 1));
            $cart->save();
            $checkoutSession->setCartWasUpdated(true);

            Mage::dispatchEvent('checkout_cart_add_product_complete', array(
                'product'  => $product,
                'request'  => $this->getRequest(),
                'response' => $this->getResponse(),
            ));

            $checkoutSession->addSuccess(Mage::helper('checkout')->__(
                '%s was added to your shopping cart.',
                Mage::helper('core')->escapeHtml($product->getName())
            ));
        } catch (Mage_Core_Exception $e) {
            $checkoutSession->addError(Mage::helper('core')->escapeHtml($e->getMessage()));
        } catch (Exception $e) {
            Mage::logException($e);
            $checkoutSession->addError(Mage::helper('checkout')->__('Cannot add the item to shopping cart.'));
        }

        $this->_redirectAfterAdd($pending, true);
    }

    protected function _redirectAfterAdd($pending, $productAdded = false)
    {
        if ($productAdded && Mage::getStoreConfigFlag('checkout/cart/redirect_to_cart')) {
            $this->_redirect('checkout/cart');
        } elseif (!empty($pending['return_url'])) {
            $this->_redirectUrl($pending['return_url']);
        } else {
            $this->_redirect('customer/account');
        }
    }

    protected function _canCustomerGroupBuy($groupId)
    {
        if (!Mage::getStoreConfigFlag('themeconfig/themeconfig_group_customer_groups/themeconfig_specific_groups_sell')) {
            return true;
        }

        $approvedGroups = explode(',', Mage::getStoreConfig('themeconfig/themeconfig_group_customer_groups/themeconfig_specific_groups_select'));

        return in_array((string) $groupId, $approvedGroups, true);
    }
}
