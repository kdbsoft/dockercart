<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Log class
*/
class Log {
	private $handle;
	
	/**
	 * Constructor
	 *
	 * @param	string	$filename
 	*/
	public function __construct($filename) {
		$this->handle = fopen(DIR_LOGS . $filename, 'a');

		// Application logs carry customer data (e-mails, order payloads, webhook
		// bodies) and are written by www-data with the image's umask (0644).
		// Tighten every file the moment it is opened: group read+write for the
		// staff group (www-data writes them through that group), never
		// world-readable. 0660 — not 0640 — is required: the group bit is the
		// writer's permission, and dropping it makes the next request fail with
		// "fopen(error.log): Permission denied". logrotate keeps the mode
		// (copytruncate, no create).
		if ($this->handle) {
			@chmod(DIR_LOGS . $filename, 0660);
		}
	}
	
	/**
     * 
     *
     * @param	string	$message
     */
	public function write($message) {
		fwrite($this->handle, date('Y-m-d G:i:s') . ' - ' . print_r($message, true) . "\n");
	}
	
	/**
     * 
     *
     */
	public function __destruct() {
		fclose($this->handle);
	}
}