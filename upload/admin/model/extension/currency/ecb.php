<?php
class ModelExtensionCurrencyEcb extends Model {

	public function editValueByCode($code, $value) {
		$this->db->query("UPDATE `" . DB_PREFIX . "currency` SET `value` = '" . (float)$value . "', `date_modified` = NOW() WHERE `code` = '" . $this->db->escape((string)$code) . "'");
		$this->cache->delete('currency');
	}

	/**
	 * Fetch ECB rates and store them relative to the store's base currency.
	 *
	 * @param bool $force bypass the automatic-update cooldown (manual refresh)
	 * @return bool whether rates were actually updated
	 */
	public function refresh($force = false) {
		if ($this->config->get('currency_ecb_status')) {
			if ($this->config->get('config_currency_engine') == 'ecb') {
				$default = $this->config->get('config_currency');

				// The cooldown is for automatic updates only. Saving the base
				// currency in Localisation -> Currencies stamps its date_modified,
				// which used to turn every manual refresh into a silent no-op.
				if (!$force && $this->isRecentlyModified($default)) {
					return true;
				}

				$updated = false;

				$curl = curl_init();

				curl_setopt($curl, CURLOPT_URL, 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
				curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
				curl_setopt($curl, CURLOPT_HEADER, false);
				curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
				curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 30);
				curl_setopt($curl, CURLOPT_TIMEOUT, 30);

			$response = curl_exec($curl);

			if ($response) {
					$dom = new \DOMDocument('1.0', 'UTF-8');
					$dom->loadXml($response);

					$cube = $dom->getElementsByTagName('Cube')->item(0);

					$currencies = [];

					$currencies['EUR'] = 1.0000;

					foreach ($cube->getElementsByTagName('Cube') as $currency) {
						if ($currency->getAttribute('currency')) {
							$currencies[$currency->getAttribute('currency')] = $currency->getAttribute('rate');
						}
					}

					if (!isset($currencies['UAH'])) {
						$curl = curl_init();

						curl_setopt($curl, CURLOPT_URL, 'https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange?json');
						curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
						curl_setopt($curl, CURLOPT_HEADER, false);
						curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
						curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 30);
						curl_setopt($curl, CURLOPT_TIMEOUT, 30);

						$nbu_response = curl_exec($curl);

						if ($nbu_response) {
							$nbu_rates = json_decode($nbu_response, true);

							if (is_array($nbu_rates)) {
								foreach ($nbu_rates as $nbu_rate) {
									if ($nbu_rate['cc'] === 'EUR') {
										$currencies['UAH'] = (float)$nbu_rate['rate'];
										break;
									}
								}
							}
						}

					}

					$default = $this->config->get('config_currency');

					if (isset($currencies[$default])) {
						$this->load->model('localisation/currency');

						$results = $this->model_localisation_currency->getCurrencies();

						foreach ($results as $result) {
							if (isset($currencies[$result['code']])) {
								$from = $currencies['EUR'];

								$to = $currencies[$result['code']];

								$this->editValueByCode($result['code'], 1 / ($currencies[$default] * ($from / $to)));
							}
						}

						$this->editValueByCode($default, '1.00000');

						$updated = true;
					}
				}
				return $updated;
			}
		}
		return false;
	}

	/**
	 * Whether the base currency row was touched within the cooldown window.
	 *
	 * @param string $code
	 * @return bool
	 */
	public function isRecentlyModified($code) {
		$query = $this->db->query("SELECT `date_modified` FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $this->db->escape((string)$code) . "'");

		if (!$query->num_rows) {
			return false;
		}

		$modified = strtotime((string)$query->row['date_modified']);

		return $modified !== false && $modified > time() - 3600;
	}
}
