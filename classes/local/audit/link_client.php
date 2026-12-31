<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_semesterprep\local\audit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Asks other web servers whether an address works.
 *
 * Teachers can write any address into a course, so this is a way to make the server call hosts of their choice. The
 * security settings of the site for outgoing requests are therefore asked before each request, also after a redirect,
 * and nothing but the status leaves this class.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class link_client {
    /** @var int seconds for one request */
    private const TIMEOUT = 15;

    /** @var int bytes after which a download is stopped */
    private const MAX_BYTES = 65536;

    /**
     * Does the site forbid requests to this address?
     *
     * @param string $url address
     * @return bool
     */
    public function is_blocked(string $url): bool {
        // Asked here and not left to the request itself, which would write each refusal into the log.
        return (new \core\files\curl_security_helper())->url_is_blocked($url);
    }

    /**
     * Sends one request and does not follow redirects.
     *
     * @param string $url address
     * @param bool $head ask for the header only
     * @return array ['code' => status or 0, 'location' => target of a redirect, 'error' => number of the cURL error]
     */
    public function request(string $url, bool $head): array {
        $curl = new \curl();
        $options = [
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_CONNECTTIMEOUT' => 8,
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            // Moodle does not check certificates by default, but browsers do.
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];
        if ($head) {
            $curl->head($url, $options);
        } else {
            $options['CURLOPT_NOPROGRESS'] = false;
            $options['CURLOPT_PROGRESSFUNCTION'] = fn($handle, $total, $loaded) => $loaded > self::MAX_BYTES ? 1 : 0;
            $curl->get($url, [], $options);
        }
        $info = (array) $curl->get_info();
        return [
            'code' => (int) ($info['http_code'] ?? 0),
            'location' => (string) ($info['redirect_url'] ?? ''),
            'error' => (int) $curl->get_errno(),
        ];
    }
}
