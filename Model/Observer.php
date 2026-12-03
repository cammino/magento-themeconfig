<?php
class Cammino_Themeconfig_Model_Observer extends Mage_GoogleAnalytics_Model_Observer {

    // Tempo (s) que o produto B2B fica aguardando o login para ser adicionado ao carrinho
    const B2B_PENDING_PRODUCT_LIFETIME = 3600;

    private $settings;

	public function __construct(){
		$this->settings = Mage::getModel('themeconfig/settings');
    }
    
    /**
	* Após salvar as opções nas configs do admin da Cammino Store, atualiza as informações
	* @return void
	*/
    public function saveSettings() {
        $this->saveStoreBasicInformation();
        $this->saveStorePhones();
        $this->saveStoreEmails();
        $this->saveStoreTrackings();
        $this->saveStorePayments();
    }

    /**
	* Atualiza as informações de configurações básicas da loja, como nome, endereço etc
	* @return void
	*/
    public function saveStoreBasicInformation() {
        $configName = 'themeconfig/themeconfig_store_basic_info/themeconfig_store_basic_info_force_update';
        
        if(Mage::getStoreConfig($configName) == "1") {
            $this->settings->saveBasicInformation();
        }

        Mage::getModel('core/config')->saveConfig($configName, "0");
    }

    /**
	* Atualiza as informações de telefones da loja
	* @return void
	*/
    public function saveStorePhones() {
        $configName = 'themeconfig/themeconfig_group_phones/themeconfig_telephones_force_update';
        
        if(Mage::getStoreConfig($configName) == "1") {
            $this->settings->savePhones();
        }

        Mage::getModel('core/config')->saveConfig($configName, "0");
    }

    /**
	* Atualiza as informações de emails da loja
	* @return void
	*/
    public function saveStoreEmails() {
        $configName = 'themeconfig/themeconfig_group_mails/themeconfig_mail_force_update';
        
        if(Mage::getStoreConfig($configName) == "1") {
            $this->settings->saveEmails();
        }

        Mage::getModel('core/config')->saveConfig( $configName, "0" );
    }
    
    /**
	* Atualiza as informações de tracking da loja
	* @return void
	*/
    public function saveStoreTrackings() {
        $configName = 'themeconfig/themeconfig_group_scripts/themeconfig_trackings_force_update';
        
        if(Mage::getStoreConfig($configName) == "1") {
            $this->settings->saveTrackingFacebookPixelId();
            $this->settings->saveTrackingGokeep();
            $this->settings->saveTrackingGoogleAnalytics();
        }

        Mage::getModel('core/config')->saveConfig($configName, "0");
    }
    
    /**
	* Atualiza as informações de pagamento da loja
	* @return void
	*/
    public function saveStorePayments() {
        $configName = 'themeconfig/themeconfig_group_payment/themeconfig_payment_force_update';
        
        if(Mage::getStoreConfig($configName) == "1") {
        }

        Mage::getModel('core/config')->saveConfig($configName, "0");
    }

    public function redirectProductPage(Varien_Event_Observer $observer) {
        $request = Mage::app()->getRequest();
        $redirectUrl = $this->_decodeRedirectUrl($request->getParam('redirect_product'));

        if ($redirectUrl) {
            Mage::getSingleton('customer/session')->setBeforeAuthUrl($redirectUrl);
        }

        $this->_savePendingB2bProduct($request->getParam('b2b_add_product'), $redirectUrl);
    }

    /**
	* B2B: após login/cadastro, adiciona ao carrinho o produto que o cliente
	* tentou comprar deslogado e o devolve para a página em que estava
	* @return void
	*/
    public function addPendingB2bProductToCart(Varien_Event_Observer $observer) {
        $session = Mage::getSingleton('customer/session');
        $pending = $session->getThemeconfigB2bPendingProduct();

        // Login falhou ou cadastro aguardando confirmação: mantém pendente para a próxima tentativa
        if (empty($pending) || !$session->isLoggedIn()) {
            return;
        }

        $session->unsThemeconfigB2bPendingProduct();

        if ((time() - $pending['time']) > self::B2B_PENDING_PRODUCT_LIFETIME) {
            return;
        }

        if (!$this->_canCustomerGroupBuy($session->getCustomerGroupId())) {
            return;
        }

        $controller = $observer->getEvent()->getControllerAction();
        $response = $controller->getResponse();
        $checkoutSession = Mage::getSingleton('checkout/session');
        $store = Mage::app()->getStore();

        $product = Mage::getModel('catalog/product')
            ->setStoreId($store->getId())
            ->load($pending['product_id']);

        if (!$product->getId()
            || !in_array($store->getWebsiteId(), $product->getWebsiteIds())
            || !$product->isVisibleInSiteVisibility()
            || !$product->isSaleable()) {
            return;
        }

        // Produtos que precisam de opções (configurável, bundle, opções obrigatórias): leva para a página do produto
        if ($product->isComposite() || $product->getTypeInstance(true)->hasRequiredOptions($product)) {
            $checkoutSession->addNotice(Mage::helper('checkout')->__('Please specify the product\'s option(s).'));
            $response->setRedirect($product->getProductUrl());
            return;
        }

        try {
            $cart = Mage::getSingleton('checkout/cart');
            $cart->addProduct($product, array('qty' => 1));
            $cart->save();
            $checkoutSession->setCartWasUpdated(true);

            Mage::dispatchEvent('checkout_cart_add_product_complete', array(
                'product'  => $product,
                'request'  => $controller->getRequest(),
                'response' => $response,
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

        if (Mage::getStoreConfigFlag('checkout/cart/redirect_to_cart')) {
            $response->setRedirect(Mage::getUrl('checkout/cart'));
        } elseif (!empty($pending['return_url'])) {
            $response->setRedirect($pending['return_url']);
        }
    }

    /**
	* Decodifica a URL de retorno (base64) e só a aceita se for desta loja
	* @return string|null
	*/
    protected function _decodeRedirectUrl($encoded) {
        if (empty($encoded)) {
            return null;
        }

        // O PHP já decodifica a query string; um urldecode extra transformaria "+" do base64 em espaço
        $url = base64_decode($encoded, true);

        if ($url !== false && strpos($url, Mage::getBaseUrl()) === 0) {
            return $url;
        }

        return null;
    }

    protected function _savePendingB2bProduct($productId, $returnUrl) {
        $productId = (int) $productId;

        if ($productId <= 0 || !Mage::getStoreConfigFlag('themeconfig/themeconfig_group_customer_groups/themeconfig_specific_groups_sell')) {
            return;
        }

        Mage::getSingleton('customer/session')->setThemeconfigB2bPendingProduct(array(
            'product_id' => $productId,
            'return_url' => $returnUrl,
            'time'       => time(),
        ));
    }

    protected function _canCustomerGroupBuy($groupId) {
        if (!Mage::getStoreConfigFlag('themeconfig/themeconfig_group_customer_groups/themeconfig_specific_groups_sell')) {
            return true;
        }

        $approvedGroups = explode(',', Mage::getStoreConfig('themeconfig/themeconfig_group_customer_groups/themeconfig_specific_groups_select'));

        return in_array((string) $groupId, $approvedGroups, true);
    }
}