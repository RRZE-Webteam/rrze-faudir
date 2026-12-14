<?php

declare(strict_types=1);

use RRZE\FAUdir\API;
use RRZE\FAUdir\Cache;
use RRZE\FAUdir\Config;
use RRZE\FAUdir\Constants;

/** Exercise regular directory reads, administrative searches and site-local cache invalidation. */
final class ApiCacheTest extends WP_UnitTestCase {
    private const ID = 'a123456789';
    private const QUERY = ['lq' => 'identifier=' . self::ID];
    private API $api;
    private string $body = '{"data":[]}';
    private int $requests = 0;
    private array $lifetimes = [];

    /** Supply offline directory responses and capture the actual expiration passed to WordPress. */
    public function set_up(): void {
        parent::set_up();
        update_option('rrze_faudir_options', ['api_key' => 'fixture']);
        $this->api = new API(new Config());
        add_filter('pre_http_request', [$this, 'directoryResponse'], 1, 3);
        $hook = version_compare(get_bloginfo('version'), '6.8', '<') ? 'setted_transient' : 'set_transient';
        add_action($hook, [$this, 'recordLifetime'], 10, 3);
    }

    /**
     * Intercept only FAUdir calls with the current fixture.
     *
     * @param mixed $previous Earlier filter result.
     * @param array $args Request options.
     * @param string $url Requested URL.
     * @return mixed HTTP response or the earlier filter result.
     */
    public function directoryResponse($previous, array $args, string $url) {
        if (!str_starts_with($url, Constants::API_BASE_URL)) {
            return $previous;
        }
        $this->requests++;
        return ['response' => ['code' => 200], 'body' => $this->body];
    }

    /**
     * Record API writes without waiting for a real transient to expire.
     *
     * @param string $key Transient name.
     * @param mixed $value Stored data.
     * @param int $seconds Lifetime given to WordPress.
     */
    public function recordLifetime(string $key, $value, int $seconds): void {
        if (str_starts_with($key, Constants::TRANSIENT_PREFIX_API)) {
            $this->lifetimes[] = $seconds;
        }
    }

    /** Ordinary empty lists and positive searches retain their normal lifetime and jitter. */
    public function testOnlyEmptyAdminSearchesExpireAfterFiveMinutes(): void {
        $this->api->getPersons(60, 0, self::QUERY);
        $this->api->getContacts(1, 0, self::QUERY);
        for ($i = 0; $i < 2; $i++) {
            self::assertSame(['data' => []], $this->api->searchPersons(60, 0, self::QUERY));
            self::assertSame(['data' => []], $this->api->searchContacts(1, 0, self::QUERY));
        }
        $this->body = '{"data":[{"identifier":"a123456789","givenName":"Sample"}]}';
        $this->api->searchPersons(60, 0, ['q' => 'Sample']);

        self::assertSame(5, $this->requests);
        self::assertCount(5, $this->lifetimes);
        self::assertSame([300, 300], array_slice($this->lifetimes, 2, 2));
        foreach ([0, 1, 4] as $index) {
            self::assertGreaterThanOrEqual(120 * MINUTE_IN_SECONDS, $this->lifetimes[$index]);
            self::assertLessThanOrEqual(125 * MINUTE_IN_SECONDS, $this->lifetimes[$index]);
        }
    }

    /** A reported failure or an invalid list must allow the next identical request to reach FAUdir. */
    public function testSearchErrorsAreNeverCachedAsEmptyResults(): void {
        foreach ([
            '{"data":[],"error":"failed"}', '{"data":[],"errors":["failed"]}', '{"data":[],"success":false}',
            '{"data":{}}', '{"data":[null]}', '{}', 'invalid',
        ] as $body) {
            $this->body = $body;
            self::assertNull($this->api->searchPersons(60, 0, self::QUERY));
        }
        $this->body = '{"data":[],"error":"failed"}';
        self::assertNull($this->api->getPersons(60, 0, self::QUERY));
        self::assertSame([], $this->lifetimes);
        $this->body = '{"data":[]}';
        self::assertSame(['data' => []], $this->api->searchPersons(60, 0, self::QUERY));
        self::assertSame([300], $this->lifetimes);
    }

    /** A list purge keeps the freshly loaded person, contact and organization data available. */
    public function testPersonListPurgeIsSelective(): void {
        $this->body = '{"identifier":"a123456789"}';
        $this->api->getPerson(self::ID);
        $this->api->getContact(self::ID);
        $this->api->getOrgById(self::ID);
        $this->body = '{"data":[]}';
        foreach ([false, true] as $invalidate) {
            if ($invalidate) {
                Cache::invalidatePersonLists();
            }
            $this->api->getPersons(60, 0, self::QUERY);
            $this->api->searchPersons(60, 0, self::QUERY);
            $this->api->getContacts(1, 0, self::QUERY);
            $this->api->searchContacts(1, 0, self::QUERY);
            self::assertSame(['identifier' => self::ID], $this->api->getPerson(self::ID));
            self::assertSame(['identifier' => self::ID], $this->api->getContact(self::ID));
            self::assertSame(['identifier' => self::ID], $this->api->getOrgById(self::ID));
            $this->api->getOrgList(10, 0, ['q' => 'Sample']);
            self::assertSame($invalidate ? 12 : 8, $this->requests);
        }
    }

    /** A purge during the HTTP round trip must keep old responses out of the new generation. */
    public function testPurgeDuringRequestPreventsStaleWrite(): void {
        add_filter('pre_http_request', [Cache::class, 'invalidateApi'], 0, 0);
        try {
            self::assertSame(['data' => []], $this->api->searchPersons(60, 0, self::QUERY));
            self::assertSame([], $this->lifetimes);
        } finally {
            remove_filter('pre_http_request', [Cache::class, 'invalidateApi'], 0);
        }
        $this->body = '{"data":[{"identifier":"a123456789","givenName":"Sample"}]}';
        self::assertSame('Sample', $this->api->searchPersons(60, 0, self::QUERY)['data'][0]['givenName']);
        self::assertSame(2, $this->requests);
    }

    /**
     * Invalidate one site's keys even when WordPress stores transients outside the options table.
     *
     * @group ms-required
     */
    public function testApiPurgeIsSiteLocalWithExternalObjectCache(): void {
        $other = self::factory()->blog->create();
        $cache = new Cache(Constants::API_BASE_URL);
        $url = Constants::API_BASE_URL . 'persons?limit=1';
        $original = wp_using_ext_object_cache(true);
        try {
            $initial = $cache->getTransientKeyForPerson(self::ID);
            self::assertSame('faudir_api_person_' . self::ID, $initial);
            set_transient($initial, ['name' => 'First'], 600);
            switch_to_blog($other);
            try {
                set_transient($initial, ['name' => 'Second'], 600);
                Cache::invalidateApi();
                Cache::invalidatePersonLists();
                self::assertNotSame($initial, $cache->getTransientKeyForPerson(self::ID));
                self::assertSame(['name' => 'Second'], get_transient($initial));
                self::assertLessThanOrEqual(172, strlen($cache->buildTransientKey($url, str_repeat('x', 200))));
            } finally {
                restore_current_blog();
            }
            self::assertSame($initial, $cache->getTransientKeyForPerson(self::ID));
            self::assertSame(['name' => 'First'], $this->api->getPerson(self::ID));
        } finally {
            wp_using_ext_object_cache($original);
        }
    }
}
