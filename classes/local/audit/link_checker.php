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

/**
 * Finds out which addresses of a course do not work.
 *
 * Addresses of this site and embedded files are looked up in the database at once. Addresses elsewhere are read from
 * the table of known results; those that are missing there are asked by the background task with check_waiting().
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class link_checker {
    /** @var string the address works */
    public const OK = 'ok';

    /** @var string[] states that count as a fault */
    public const BAD = ['notfound', 'server', 'ssl', 'unreachable', 'othercourse', 'gone', 'filemissing'];

    /** @var int[] cURL errors that have to do with the certificate or encryption */
    private const SSL_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    /** @var int most redirects followed */
    private const MAX_REDIRECTS = 5;

    /** @var int most addresses of one course that are asked */
    public const MAX_LINKS = 3000;

    /** @var array|null addresses, see collect() */
    private ?array $links = null;

    /** @var float[] time of the last request by host */
    private array $lastrequest = [];

    /**
     * Constructor.
     *
     * @param course_content $content the course
     */
    public function __construct(
        /** @var course_content the course */
        private readonly course_content $content,
    ) {
    }

    /**
     * All addresses with what is known about them.
     *
     * @return array list of ['url', 'items' => text_item[], 'state' => name or null if not known yet, 'code', 'target']
     */
    public function check_known(): array {
        $links = $this->collect();
        $known = $this->known_states(array_keys(array_filter($links, fn($link) => $link['external'])));
        foreach ($links as $key => $link) {
            if ($link['external']) {
                [$links[$key]['state'], $links[$key]['code'], $links[$key]['target']] = $known[$key] ?? [null, 0, ''];
            }
        }
        return array_values($links);
    }

    /**
     * Collects the addresses of all texts.
     *
     * @return array key => ['url', 'items', 'external' => bool, 'state', 'code', 'target']
     */
    private function collect(): array {
        if ($this->links !== null) {
            return $this->links;
        }
        $this->links = [];
        foreach ($this->content->scan() as $scan) {
            foreach ($scan['links'] as $url) {
                $this->add($url, $scan['item']);
            }
        }
        foreach ($this->content->texts() as $item) {
            if ($item->islink) {
                $this->add($item->html, $item);
            }
        }
        return $this->links;
    }

    /**
     * Adds one address.
     *
     * @param string $url address as written in the text
     * @param text_item $item text
     */
    private function add(string $url, text_item $item): void {
        global $CFG;
        $url = trim($url);
        if (str_starts_with($url, '@@PLUGINFILE@@')) {
            $this->add_file($url, $item);
            return;
        }
        $url = str_starts_with($url, '//') ? 'https:' . $url : $url;
        $url = preg_replace('/#.*$/s', '', $url);
        if (!preg_match('~^https?://[^/\s]~i', $url) || strlen($url) > 4000) {
            return;
        }
        $path = $this->own_path($url, $CFG->wwwroot);
        if (!isset($this->links[$url]) && count($this->links) >= self::MAX_LINKS) {
            return;
        }
        if (!isset($this->links[$url])) {
            $state = $path === null ? null : $this->check_own($path);
            $this->links[$url] = [
                'url' => $url, 'items' => [], 'external' => $path === null, 'state' => $state, 'code' => 0, 'target' => '',
            ];
        }
        $this->links[$url]['items'][] = $item;
    }

    /**
     * Path of an address on this site.
     *
     * @param string $url address
     * @param string $root address of this site
     * @return string|null null for another site
     */
    private function own_path(string $url, string $root): ?string {
        // Old texts often name the site with http, although it has moved to https.
        $strip = fn($address) => preg_replace('~^https?://~i', '', $address);
        [$url, $root] = [$strip($url), $strip($root)];
        if (strcasecmp($url, $root) === 0) {
            return '/';
        }
        return strncasecmp($url, $root . '/', strlen($root) + 1) === 0 ? substr($url, strlen($root)) : null;
    }

    /**
     * Embedded files must be there.
     *
     * @param string $url address that starts with the placeholder of Moodle
     * @param text_item $item text
     */
    private function add_file(string $url, text_item $item): void {
        if ($item->filearea === '') {
            return;
        }
        $name = rawurldecode((string) strtok(substr($url, strlen('@@PLUGINFILE@@')), '?#'));
        $names = array_column($this->content->files()[$item->file_key()] ?? [], 0);
        $this->links[$item->file_key() . $name] = [
            'url' => ltrim($name, '/'),
            'items' => [$item],
            'external' => false,
            'state' => in_array($name, $names, true) ? self::OK : 'filemissing',
            'code' => 0,
            'target' => '',
        ];
    }

    /**
     * Checks an address of this site in the database.
     *
     * Activities and courses are what goes wrong after a course was copied. Other pages are taken as working.
     *
     * @param string $path path with parameters
     * @return string state
     */
    private function check_own(string $path): string {
        global $DB;
        if (!preg_match('~^/(mod/\w+|course)/view\.php\?(?:.*&)?(?:amp;)?id=(\d{1,18})~', $path, $part)) {
            return self::OK;
        }
        $id = (int) $part[2];
        if ($part[1] === 'course') {
            $course = $DB->record_exists('course', ['id' => $id]) ? $id : 0;
        } else {
            $course = (int) $DB->get_field('course_modules', 'course', ['id' => $id, 'deletioninprogress' => 0]);
        }
        if (!$course) {
            return 'gone';
        }
        // The front page is open to everybody.
        return $course === (int) $this->content->course->id || $course === (int) SITEID ? self::OK : 'othercourse';
    }

    /**
     * Stored results that are not too old.
     *
     * @param string[] $urls addresses
     * @return array url => [state, code, target]
     */
    private function known_states(array $urls): array {
        global $DB;
        $hashes = [];
        foreach ($urls as $url) {
            $hashes[sha1($url)] = $url;
        }
        $states = [];
        $since = time() - max(1, (int) get_config('tool_semesterprep', 'linkcachedays')) * DAYSECS;
        foreach (array_chunk(array_keys($hashes), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk);
            $rows = $DB->get_records_select(
                'tool_semesterprep_links',
                "urlhash $in AND timechecked > ?",
                array_merge($params, [$since]),
                '',
                'urlhash, state, httpcode, target'
            );
            foreach ($rows as $row) {
                $states[$hashes[$row->urlhash]] = [$row->state, (int) $row->httpcode, (string) $row->target];
            }
        }
        return $states;
    }

    /**
     * Forgets results that were not good, so that they are asked again.
     *
     * Not those of the last minutes: pressing the button again and again must not become a flood for other servers.
     */
    public function forget_faults(): void {
        global $DB;
        $urls = array_keys(array_filter($this->collect(), fn($link) => $link['external']));
        foreach (array_chunk(array_map('sha1', $urls), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select(
                'tool_semesterprep_links',
                "urlhash $in AND state <> ? AND timechecked < ?",
                array_merge($params, [self::OK, time() - 10 * MINSECS])
            );
        }
    }

    /**
     * Asks for the addresses without a result. For background tasks only.
     *
     * @param int $seconds time after which the rest is left for another run
     * @return int number of addresses still waiting
     */
    public function check_waiting(int $seconds): int {
        $waiting = array_column(array_filter($this->check_known(), fn($link) => $link['state'] === null), 'url');
        $end = hrtime(true) + $seconds * 1e9;
        // Taking the hosts in turns lets one wait while the others answer.
        $hosts = [];
        foreach ($waiting as $url) {
            $hosts[strtolower((string) parse_url($url, PHP_URL_HOST))][] = $url;
        }
        $left = count($waiting);
        while ($hosts) {
            foreach (array_keys($hosts) as $host) {
                if (hrtime(true) > $end) {
                    return $left;
                }
                $url = array_shift($hosts[$host]);
                $this->store($url, $this->ask($url));
                $left--;
                if (!$hosts[$host]) {
                    unset($hosts[$host]);
                }
            }
        }
        return 0;
    }

    /**
     * Asks for one address and follows redirects.
     *
     * @param string $url address
     * @return array state, status, target
     */
    public function ask(string $url): array {
        $client = \core\di::get(link_client::class);
        [$current, $moved] = [$url, false];
        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            if ($client->is_blocked($current)) {
                return ['blocked', 0, ''];
            }
            $answer = $this->request($client, $current);
            $code = $answer['code'];
            if ($code < 300 || $code >= 400 || $answer['location'] === '') {
                [$state, $code] = $this->judge($answer);
                // A new address is worth a remark only if it works.
                return $state === self::OK && $moved ? ['moved', $moved, $current] : [$state, $code, ''];
            }
            if (!preg_match('~^https?://~i', $answer['location'])) {
                return ['restricted', $code, ''];
            }
            $moved = $moved || !in_array($code, [301, 308]) ? $moved : $code;
            $current = $answer['location'];
        }
        return ['unreachable', 0, ''];
    }

    /**
     * Sends a request, politely.
     *
     * @param link_client $client client
     * @param string $url address
     * @return array answer of the client
     */
    private function request(link_client $client, string $url): array {
        $this->wait_for(strtolower((string) parse_url($url, PHP_URL_HOST)));
        $answer = $client->request($url, true);
        if ($answer['code'] >= 400 || (!$answer['code'] && !in_array($answer['error'], [6, 7, 28, ...self::SSL_ERRORS]))) {
            // Many servers do not know requests for the header only, and answer with any kind of error.
            $answer = $client->request($url, false);
        }
        return $answer;
    }

    /**
     * Keeps a distance between two requests to the same server.
     *
     * @param string $host name of the server
     */
    private function wait_for(string $host): void {
        $distance = (int) get_config('tool_semesterprep', 'linkdelay') / 1000;
        $wait = ($this->lastrequest[$host] ?? 0) + $distance - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $this->lastrequest[$host] = microtime(true);
    }

    /**
     * What an answer means for the teacher.
     *
     * @param array $answer answer of the client
     * @return array state and status
     */
    private function judge(array $answer): array {
        $code = $answer['code'];
        if (!$code) {
            return [in_array($answer['error'], self::SSL_ERRORS) ? 'ssl' : 'unreachable', 0];
        }
        if ($code >= 200 && $code < 400) {
            return [self::OK, $code];
        }
        // Pages behind a login, and servers that turn away programs: only a person can tell.
        if (!in_array($code, [404, 410]) && $code < 500) {
            return ['restricted', $code];
        }
        return [$code >= 500 ? 'server' : 'notfound', $code];
    }

    /**
     * Stores a result.
     *
     * @param string $url address
     * @param array $result state, status, target
     */
    private function store(string $url, array $result): void {
        global $DB;
        $row = (object) [
            'urlhash' => sha1($url), 'state' => $result[0], 'httpcode' => $result[1],
            // Written by another server, so it can be anything.
            'target' => fix_utf8($result[2]),
            'timechecked' => time(),
        ];
        $id = $DB->get_field('tool_semesterprep_links', 'id', ['urlhash' => $row->urlhash]);
        try {
            if ($id) {
                $DB->update_record('tool_semesterprep_links', (object) (['id' => $id] + (array) $row));
            } else {
                $DB->insert_record('tool_semesterprep_links', $row);
            }
        } catch (\dml_write_exception $e) {
            // Another task has checked the same address at the same moment. Its result is as good as this one.
            mtrace('  Address stored by another task.');
        }
    }
}
