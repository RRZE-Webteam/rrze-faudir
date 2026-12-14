<?php

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

class API {
    /** Maximum duration of one request to the directory, in seconds. */
    public const HTTP_TIMEOUT = 15;

    /** A successful exact identifier search confirmed that the person is absent. */
    public const PERSON_MISSING = 'faudir_person_missing';

    private string $baseUrl = Constants::API_BASE_URL;
    private int $default_limit = Constants::DEFAULT_LIMIT;
    private string $api_key;
    private Config $config;
    private Cache $cache;

    public function __construct(Config $config) {
        $this->config = $config;
        if (!empty($this->config->get('api-baseurl'))) {
            $this->baseUrl = $this->config->get('api-baseurl');
        }
        $this->cache = new Cache($this->baseUrl);
        $this->api_key = FaudirUtils::getKey();
        
        if (empty($this->api_key)) {
            do_action( 'rrze.log.error',"FAUdir\API (__construct): API Key empty.");
        }
    }
    
   
    public static function isUsingNetworkKey(): bool {
        if (!is_multisite()) {
            return false;
        }

        $settingsOptions = get_site_option('rrze_settings');
        if (is_object($settingsOptions)) {
            return !empty($settingsOptions->plugins->faudir_public_apiKey);
        }
        if (is_array($settingsOptions)) {
            return !empty($settingsOptions['plugins']['faudir_public_apiKey']);
        }

        return false;
    }

    public static function getKey(): string {
        if (self::isUsingNetworkKey()) {
            $settingsOptions = get_site_option('rrze_settings');

            if (is_object($settingsOptions)) {
                return (string) ($settingsOptions->plugins->faudir_public_apiKey ?? '');
            }
            if (is_array($settingsOptions)) {
                return (string) ($settingsOptions['plugins']['faudir_public_apiKey'] ?? '');
            }

            return '';
        }
        $options = get_option('rrze_faudir_options');
        if (!is_array($options)) {
            return '';
        }

        $key = $options['api_key'] ?? '';
        return is_string($key) ? trim($key) : '';
    }

    public function getApiBaseUrl(): string {
        return $this->baseUrl;
    }
    
    
    /**
     * Read a person through the regular directory cache.
     *
     * @param string $input FAUdir person identifier or public profile URL.
     * @return array|null Directory data, or null when it cannot be loaded.
     */
    public function getPerson(string $input): ?array {
        if ($this->api_key === '') {
            do_action( 'rrze.log.error', "FAUdir\API (getPerson): API Key missing.");
            return null;
        }
        $personId = FaudirUtils::sanitizePersonId($input);       
        if ($personId === null) {
            do_action('rrze.log.error', "FAUdir\\API (getPerson): Invalid personId {$input}.");
            return null;
        }
        $url = trailingslashit($this->baseUrl) . 'persons/' . $personId;      
        $cacheKeyBasis = Constants::TRANSIENT_KEY_PERSON_PREFIX . $personId;
        return $this->makeRequest($url, 'GET', null, $cacheKeyBasis);
    }

    /**
     * Check the current directory record before making a publication decision.
     *
     * @param string $personId Identifier stored on the WordPress profile.
     * @return array|\WP_Error Matching live record, PERSON_MISSING, or a technical error.
     */
    public function checkPersonAvailability(string $personId): array|\WP_Error {
        $personId = trim($personId);
        if (str_starts_with($personId, Constants::FAUDIR_PUBLIC_PERSON_PREFIX)) {
            $personId = substr($personId, strlen(Constants::FAUDIR_PUBLIC_PERSON_PREFIX));
            $personId = explode('/', $personId, 2)[0];
        }
        $personId = strtolower(substr($personId, 0, strcspn($personId, '?#')));
        if (!FaudirUtils::isValidPersonId($personId)) {
            return new \WP_Error('faudir_invalid_person_id', __('The profile has no valid FAUdir person ID.', 'rrze-faudir'));
        }
        if ($this->api_key === '') {
            return new \WP_Error('faudir_missing_key', __('No FAUdir API key is configured.', 'rrze-faudir'));
        }

        // A missing detail record has an empty HTTP 404, indistinguishable from a gateway failure.
        // The exact list query gives a positive, paginated answer for both presence and absence.
        $url = trailingslashit($this->baseUrl) . 'persons?limit=1&offset=0&lq=' . rawurlencode('identifier=' . $personId);
        $detailKey = $this->cache->getTransientKeyForPerson($personId);
        $response = $this->requestJson($url, true);
        if (is_wp_error($response)) {
            return $response;
        }

        $records = $response['data'];
        $count = count($records);
        $pagination = $response['pagination'] ?? null;
        if ($count > 1 || !array_is_list($records) || !is_array($pagination) || $this->hasDirectoryError($response)) {
            return new \WP_Error('faudir_invalid_page', __('FAUdir returned an unexpected search result.', 'rrze-faudir'));
        }
        $expected = ['limit' => 1, 'offset' => 0, 'page' => 1, 'count' => $count, 'total' => $count, 'remaining' => 0];
        foreach ($expected as $key => $value) {
            $actual = $pagination[$key] ?? null;
            if ($actual !== $value && $actual !== (string) $value) {
                return new \WP_Error('faudir_invalid_page', __('FAUdir returned inconsistent pagination.', 'rrze-faudir'));
            }
        }
        if ($count === 0) {
            if ($detailKey !== null) {
                delete_transient($detailKey);
            }
            return new \WP_Error(self::PERSON_MISSING, __('FAUdir reports that this person was not found.', 'rrze-faudir'));
        }

        $person = $records[0];
        $identifier = $person['identifier'] ?? null;
        if (!is_array($person) || !is_string($identifier) || strtolower(trim($identifier)) !== $personId
            || !(is_string($person['givenName'] ?? null) || is_string($person['familyName'] ?? null)
                || is_array($person['contacts'] ?? null))) {
            return new \WP_Error('faudir_invalid_record', __('FAUdir returned an unexpected person record.', 'rrze-faudir'));
        }
        $detailUrl = trailingslashit($this->baseUrl) . 'persons/' . $personId;
        $this->cache->set($detailUrl, $person, Constants::TRANSIENT_KEY_PERSON_PREFIX . $personId, $detailKey);
        return $person;
    }
    
    
     /**
     * Get a person
     * @param personid
     * @return array|null on not found
     */
    public function getContact(string $contactId): ?array {
        if ($this->api_key === '') {
            do_action( 'rrze.log.error', "FAUdir\API (getContact): API Key missing.");
            return null;
        }
        $contactId = FaudirUtils::sanitizeContactId($contactId);
        if ($contactId === null) {
            do_action('rrze.log.error', 'FAUdir\API (getContact): Invalid contactId.');
            return null;
        }

        $url = trailingslashit($this->baseUrl) . 'contacts/' . $contactId;
        $cacheKeyBasis = Constants::TRANSIENT_KEY_CONTACT_PREFIX . $contactId;
        return $this->makeRequest($url, 'GET', null, $cacheKeyBasis);
    }
    
   
  
    
    
    /**
     * Read a person list through the regular directory cache.
     *
     * @param int $limit Maximum number of matches, or zero to use the default.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @param bool $retry Try a fallback name or email query if available.
     * @return array|null Directory response or null on failure.
     */
    public function getPersons(int $limit = 100, int $offset = 0, array $params = [], bool $retry = true): ?array {
        return $this->queryPersons($limit, $offset, $params, $retry, adminSearch: false);
    }

    /**
     * Search for people in the administration area with short-lived empty results.
     *
     * @param int $limit Maximum number of matches.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @return array|null Directory response or null on failure.
     */
    public function searchPersons(int $limit, int $offset, array $params): ?array {
        return $this->queryPersons($limit, $offset, $params, retry: true, adminSearch: true);
    }

    /**
     * Keep query encoding and retries consistent across the two person-list caches.
     *
     * @param int $limit Maximum number of matches.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @param bool $retry Whether a fallback query is allowed.
     * @param bool $adminSearch Use the separate admin search cache.
     * @return array|null Directory response or null on failure.
     */
    private function queryPersons(int $limit, int $offset, array $params, bool $retry, bool $adminSearch): ?array {
        if (!$this->api_key) {
            do_action( 'rrze.log.error', "FAUdir\API (getPersons): API Key missing.");           
            return null;
        }
        if (empty($params)) {
            do_action( 'rrze.log.error', "FAUdir\API (getPersons): Required params missing.");         
            return null;
        }
        $url = trailingslashit($this->baseUrl) . 'persons';
        if ($limit==0) {
            $limit = $this->default_limit;
        }
        $url .= '?limit=' . $limit . '&offset=' . $offset;
        $param_uri = '';
        
         // Define allowed query parameters and map them to their corresponding keys
        $query_params = ['q','sort', 'attrs', 'lq', 'rq', 'view','lf'];

         if (!isset($params['q'])) {
             if (!empty($params['email'])) {
                 $params['q'] = '^' . $params['email'];
             } elseif (!empty($params['identifier'])) {
                 $params['q'] = '^' . $params['identifier'];
             } elseif (!empty($params['givenName']) || !empty($params['familyName'])) {
                 $params['q'] = '^' . trim(($params['givenName'] ?? '')
                         . ' ' . ($params['familyName'] ?? ''));
             }
         }

         // Loop through the parameters and append them to the URL if they exist in $params
        foreach ($query_params as $param) {
            if (!empty($params[$param])) {
                $param_uri .= '&' . $param . '=' . $this->encodeParam($param, $params[$param]);
            }
        }

        if (!empty($param_uri)) {
            $url .= $param_uri;
            
        //    do_action( 'rrze.log.info',"FAUdir\API (getPersons): URL= ".$url);
            
            $response = $this->makeRequest($url, 'GET', adminSearch: $adminSearch);

            if ($retry && (empty($response) || empty($response['data']))) {

                // Mail & ID empty, retry with Name and First Name
                if (!empty($params['givenName']) || !empty($params['familyName'])) {
                    unset($params['q']);
                    $params['q'] = '^' . trim(($params['givenName'] ?? '')
                            . ' ' . ($params['familyName'] ?? ''));
                    return $this->queryPersons($limit, $offset, $params, false, $adminSearch);
                }

                // Still no match, retry with workplace mail
                if (!empty($params['email'])) {
                    unset($params['q']);
                    $params['q'] = $params['email'];
                    return $this->queryPersons($limit, $offset, $params, false, $adminSearch);
                }

                // No match found
                return $response;
            }

            if (!$response) {
                do_action( 'rrze.log.error',"FAUdir\API (getPersons): No response from server on {$url}.");
                return null;
            }
            return $response;
        }
        do_action( 'rrze.log.error',"FAUdir\API (getPersons): No params to query for.");
        return [];

    }   
   
   
    
    /**
     * Read a contact list through the regular directory cache.
     *
     * @param int $limit Maximum number of matches.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @return array|null Directory response or null on failure.
     */
    public function getContacts(int $limit = 20, int $offset = 0, array $params = []): ?array {
        return $this->queryContacts($limit, $offset, $params, adminSearch: false);
    }

    /**
     * Look up workplace email addresses for an administrative person search.
     *
     * @param int $limit Maximum number of matches.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @return array|null Directory response or null on failure.
     */
    public function searchContacts(int $limit, int $offset, array $params): ?array {
        return $this->queryContacts($limit, $offset, $params, adminSearch: true);
    }

    /**
     * Build the same contact query for ordinary lists and administrative searches.
     *
     * @param int $limit Maximum number of matches.
     * @param int $offset Number of matches to skip.
     * @param array $params Directory filters.
     * @param bool $adminSearch Use the separate admin search cache.
     * @return array|null Directory response or null on failure.
     */
    private function queryContacts(int $limit, int $offset, array $params, bool $adminSearch): ?array {
        if (!$this->api_key) {
            do_action('rrze.log.error', "FAUdir\API (getContacts): API Key missing.");
            return null;
        }
        if (empty($params)) {
            do_action('rrze.log.error', "FAUdir\API (getContacts): Required params missing.");
            return null;
        }
        $url = trailingslashit($this->baseUrl) . 'contacts';
        if ($limit == 0) {
            $limit = $this->default_limit;
        }
        $url .= '?limit=' . $limit . '&offset=' . $offset;
        $param_uri = '';

        $query_params = [
            'q',
            'sort',
            'attrs',
            'lq',
            'rq',
            'view',
            'lf'
        ];

        if (!isset($params['q'])) {
            if (!empty($params['email'])) {
                $params['q'] = '^' . $params['email'];
            } elseif (!empty($params['identifier'])) {
                $params['q'] = '^' . $params['identifier'];
            } elseif (!empty($params['givenName']) || !empty($params['familyName'])) {
                $params['q'] = '^' . trim(($params['givenName'] ?? '') . ' ' . ($params['familyName'] ?? ''));
            }
        }

        foreach ($query_params as $param) {
            if (!empty($params[$param])) {
                $param_uri .= '&' . $param . '=' . $this->encodeParam($param, (string) $params[$param]);
            }
        }

        if ($param_uri === '') {
            do_action('rrze.log.error', "FAUdir\API (getContacts): No params to query for.");
            return [];
        }

        $url .= $param_uri;
        $response = $this->makeRequest($url, 'GET', adminSearch: $adminSearch);
        if (!$response) {
            do_action('rrze.log.error', "FAUdir\API (getContacts): No response from server on {$url}.");
            return null;
        }

        return $response;
    }
    
    /**
    * Fetch organizations from the FAU organizations API
    * @param int $limit - Limit the number of organizations to fetch
    * @param int $offset - Offset the number of organizations to fetch
    * @param array $params - Additional query parameters
    * @return array - Array of organizations
    */
    public function getOrgList(int $limit = 100, int $offset = 0, array $params = []): ?array {
        if (!$this->api_key) {
            do_action( 'rrze.log.error', "FAUdir\API (getOrgList): API Key missing.");
            return null;
        }   
        if (empty($params)) {
            do_action( 'rrze.log.error', "FAUdir\API (getOrgList): Required params missing.");
            return null;
        }
        $url = trailingslashit($this->baseUrl) . 'organizations';
        if ($limit==0) {
            $limit = $this->default_limit;
        }
        $url .= '?limit=' . $limit . '&offset=' . $offset;
        

        $query_params = [
            'q',
            'sort',
            'attrs',
            'lq',
            'rq',
            'view',
            'lf'
        ];
        // Loop through the parameters and append them to the URL if they exist in $params
        foreach ($query_params as $param) {
            if (!empty($params[$param])) {
                $url .= '&' . $param . '=' . $this->encodeParam($param, $params[$param]);
            }
        }
        // Handle orgnr as special cases to be combined into the 'q' parameter
        if (!empty($params['orgnr'])) {
            $orgnr = FaudirUtils::sanitizeOrgnr((string) $params['orgnr']);
            if ($orgnr !== null) {
                $url .= '&q=' . urlencode('^' . $orgnr);
            }
        }
     //   do_action( 'rrze.log.info', "FAUdir\API (getOrgList): Requesting {$url}.");
        
        $response = $this->makeRequest($url, "GET");

        if (!$response) {
            do_action( 'rrze.log.error', "FAUdir\API (getOrgList): No valid response from server on {$url}.");
            return null;
        }
        return $response;
  
    }
    
    
     /**
     * Get a Organisation by id
     * @param orgid
     * @return array|null on not found
     */
    public function getOrgById(string $orgid): ?array {
        if ($this->api_key === '') {
            do_action( 'rrze.log.error', "FAUdir\API (getOrgById): API Key missing.");
            return null;
        }
        
        $orgid = FaudirUtils::sanitizeOrganizationId($orgid);
        if ($orgid === null) {
            do_action('rrze.log.error', "FAUdir\\API (getOrgById): Invalid organization id.");
            return null;
        }
        
        $url = trailingslashit($this->baseUrl) . 'organizations/' . $orgid;
        $cacheKeyBasis = Constants::TRANSIENT_KEY_ORG_PREFIX . $orgid;
        return $this->makeRequest($url, 'GET', null, $cacheKeyBasis);
    }

    /**
     * Encodes a query parameter 
     */
    private function encodeParam(string $key, string $value): string {
        return rawurlencode($value);
    }
   
    /**
     * Read a directory response from the appropriate cache or fetch it over HTTP.
     *
     * @param string $url Directory request URL.
     * @param string $method HTTP method, currently GET only.
     * @param array|null $data Additional query arguments.
     * @param string|null $cache_key_basis Optional key for an individual record.
     * @param bool $adminSearch Isolate administrative queries and briefly cache empty lists.
     * @return array|null Directory response or null on failure.
     */
    private function makeRequest(
        string $url, string $method, ?array $data = null, ?string $cache_key_basis = null, bool $adminSearch = false
    ): ?array {
        if ($this->api_key === '') {
            do_action( 'rrze.log.error', "FAUdir\API (makeRequest): API Key missing.");
            return null;
        }

        $method = strtoupper(trim($method));
        if ($method !== 'GET') {
            do_action('rrze.log.error', "FAUdir\API (makeRequest): Unsupported method {$method} for {$url}.");
            return null;
        }

        if (!empty($data)) {
            $url = add_query_arg($data, $url);
        }
        
        $url = $this->cache->normalizeUrlForCache($url);
        if ($adminSearch) {
            $cache_key_basis = 'admin_search_' . md5($url);
        }

        $cached = $this->cache->get($url, $cache_key_basis);
        if ($cached !== null && !$this->hasDirectoryError($cached)) {
            return $cached;
        }
        
        $key = $this->cache->buildTransientKey($url, $cache_key_basis);
        $decoded = $this->requestJson($url, $adminSearch);
        if (is_wp_error($decoded)) {
            do_action('rrze.log.error', "FAUdir API: {$url}: " . $decoded->get_error_message());
            return null;
        }
        if ($this->hasDirectoryError($decoded)) {
            return null;
        }

        $lifetime = null;
        if ($adminSearch) {
            foreach ($decoded['data'] as $record) {
                if (!is_array($record) || !$record) {
                    return null;
                }
            }
            if ($decoded['data'] === []) {
                $lifetime = Constants::ADMIN_EMPTY_SEARCH_MINUTES * MINUTE_IN_SECONDS;
            }
        }
        $this->cache->set($url, $decoded, $cache_key_basis, $key, $lifetime);

        return $decoded;
    }

    /**
     * Identify explicit directory errors, including those cached before the upgrade.
     *
     * @param array $response Decoded directory response.
     * @return bool Whether the server reported an error inside a successful HTTP response.
     */
    private function hasDirectoryError(array $response): bool {
        return !empty($response['error']) || !empty($response['errors']) || ($response['success'] ?? true) === false;
    }

    /**
     * Fetch an uncached JSON response while retaining transport and HTTP failures.
     *
     * @param string $url Directory endpoint URL.
     * @param bool $expectPersonList Require a direct response containing a person or contact list.
     * @return array|\WP_Error Decoded data or the cause of the failed lookup.
     */
    private function requestJson(string $url, bool $expectPersonList = false): array|\WP_Error {
        $args = [
            'headers' => ['accept' => 'application/json', 'X-API-KEY' => $this->api_key],
            'timeout' => self::HTTP_TIMEOUT,
        ];
        if ($expectPersonList) {
            // A redirect target cannot confirm the outcome of a directory search.
            $args['redirection'] = 0;
        }
        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) {
            return new \WP_Error('faudir_transport_error', $response->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300 || ($expectPersonList && $code !== 200)) {
            return new \WP_Error('faudir_http', sprintf(
                /* translators: %d: HTTP status code. */
                __('FAUdir returned HTTP %d.', 'rrze-faudir'), $code
            ), $code);
        }
        $body = wp_remote_retrieve_body($response);
        if ($expectPersonList && !is_array(json_decode($body)->data ?? null)) {
            // Decoding directly to associative arrays would also accept {"data":{}} as an empty list.
            return new \WP_Error('faudir_invalid_page', __('FAUdir returned an unexpected search result.', 'rrze-faudir'));
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return new \WP_Error('faudir_invalid_response', __('FAUdir returned an unreadable response.', 'rrze-faudir'));
        }
        return $decoded;
    }
}
