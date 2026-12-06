<?php
class ModelSettingEvent extends Model {
	/**
	 * Catalog event listeners, in trigger order.
	 *
	 * Read once per request by the event dispatcher. The rows change only when
	 * an admin adds/removes/enables an event (`ModelSettingEvent` in the
	 * admin tree drops the `event` prefix).
	 */
	function getEvents() {
		$cache_key = 'event.catalog';
		$events = $this->cache->get($cache_key);

		if (is_array($events)) {
			return $events;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "event` WHERE `trigger` LIKE 'catalog/%' AND status = '1' ORDER BY `sort_order` ASC");

		$events = $query->rows;

		$this->cache->set($cache_key, $events);

		return $events;
	}
}
