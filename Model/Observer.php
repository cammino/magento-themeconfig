<?php
class Cammino_Themeconfig_Model_Observer extends Mage_GoogleAnalytics_Model_Observer {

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
	* B2B: após login/cadastro com produto pendente, redireciona para a action que o adiciona ao carrinho.
	* A adição não é feita neste request porque, durante o login, o carrinho da sessão pode apontar
	* para um quote já removido do banco (merge do core + Cammino_Cartreset)
	* @return void
	*/
    public function redirectToPendingB2bProduct(Varien_Event_Observer $observer) {
        $session = Mage::getSingleton('customer/session');

        // Login falhou ou cadastro aguardando confirmação: mantém pendente para a próxima tentativa
        if (!$session->isLoggedIn() || !$session->getThemeconfigB2bPendingProduct()) {
            return;
        }

        $observer->getEvent()->getControllerAction()->getResponse()
            ->setRedirect(Mage::getUrl('themeconfig/b2bcart/add'));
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
}