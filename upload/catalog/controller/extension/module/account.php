<?php
class ControllerExtensionModuleAccount extends Controller {
	public function index() {
		$this->load->language('extension/module/account');

		$data['logged'] = $this->customer->isLogged();
		$data['register'] = $this->url->link('account/register', '', true);
		$data['login'] = $this->url->link('account/login', '', true);
		$data['logout'] = $this->url->link('account/logout', '', true);
		$data['forgotten'] = $this->url->link('account/forgotten', '', true);
		$data['account'] = $this->url->link('account/account', '', true);
		$data['edit'] = $this->url->link('account/edit', '', true);
		$data['password'] = $this->url->link('account/password', '', true);
		$data['address'] = $this->url->link('account/address', '', true);
		$data['wishlist'] = $this->url->link('account/wishlist');

		// Wishlist store toggle (Settings -> Store -> Option, on by default).
		$wishlist_status = $this->config->get('config_wishlist_status');

		$data['wishlist_status'] = $wishlist_status === null ? 1 : (int)$wishlist_status;

		// Account returns page toggle (Settings -> Store -> Option, on by default).
		$account_return_status = $this->config->get('config_account_return_status');

		$data['account_return_status'] = $account_return_status === null ? 1 : (int)$account_return_status;
		$data['order'] = $this->url->link('account/order', '', true);
		$data['account_download_status'] = (int)$this->config->get('config_account_download_status');
		$data['download'] = $data['account_download_status'] ? $this->url->link('account/download', '', true) : '';
		$data['reward'] = $this->url->link('account/reward', '', true);
		$data['return'] = $this->url->link('account/return', '', true);
		$data['transaction'] = $this->url->link('account/transaction', '', true);
		$data['newsletter'] = $this->url->link('account/newsletter', '', true);

		return $this->load->view('extension/module/account', $data);
	}
}