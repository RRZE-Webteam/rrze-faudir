<?php

/*
 * Person Class
 * Handles data for a single person
 */

namespace RRZE\FAUdir;

defined('ABSPATH') || exit;

use RRZE\FAUdir\FaudirUtils;


class Person {
    public string $identifier;
    public string $givenName;
    public string $familyName;
    public ?string $honorificPrefix;
    public ?string $honorificSuffix;
    public ?string $titleOfNobility;   
    public ?string $pronoun;
    public string|array|null $email;
    public string|array|null $telephone;
    public string|array|null $fax;
    public ?array $contacts;
    private array $rawdata;
    protected ?Config $config = null;
    private ?int $postid;
    private ?Contact $primary_contact;
    private ?string $currentrole;
    
    public function __construct(array $data = []) {
        $this->identifier       = (string) ($data['identifier'] ?? '');
        $this->givenName        = (string) ($data['givenName'] ?? '');
        $this->familyName       = (string) ($data['familyName'] ?? '');
        $this->honorificPrefix  = isset($data['honorificPrefix']) ? (string) $data['honorificPrefix'] : '';
        $this->honorificSuffix  = isset($data['honorificSuffix']) ? (string) $data['honorificSuffix'] : '';
        $this->titleOfNobility  = isset($data['titleOfNobility']) ? (string) $data['titleOfNobility'] : '';
        $this->pronoun          = isset($data['pronoun']) ? (string) $data['pronoun'] : '';

        $this->email            = $data['email'] ?? null;
        $this->telephone        = $data['telephone'] ?? null;
        $this->fax              = $data['fax'] ?? null;

        $this->contacts         = isset($data['contacts']) && is_array($data['contacts']) ? $data['contacts'] : null;
        $this->postid           = isset($data['postid']) ? (int) $data['postid'] : 0;
        $this->primary_contact  = null;
        $this->currentrole      = '';
        
        // Everything else that comes over data move in rawdata       
        $usedKeys = [
            'identifier',
            'givenName',
            'familyName',
            'honorificPrefix',
            'honorificSuffix',
            'titleOfNobility',
            'pronoun',
            'email',
            'telephone',
            'contacts',
            'postid'
        ];
        $remaining = array_diff_key($data, array_flip($usedKeys));
        $this->rawdata = $remaining;
    }
    
    /**
     * Aktualisiert die Eigenschaften der Person anhand der übergebenen Daten.
     * @param array $data Das Array mit den neuen Personendaten.
     */
    public function populateFromData(array $data, bool $clear = true): void {
        if ($clear) {
            $this->identifier          = '';
            $this->givenName           = '';
            $this->familyName          = '';
            $this->honorificPrefix     = '';
            $this->honorificSuffix     = '';
            $this->titleOfNobility     = '';
            $this->pronoun             = '';
            $this->email               = null;
            $this->telephone           = null;
            $this->fax                 = null;
            $this->postid              = 0;
            $this->contacts            = null;
            $this->primary_contact     = null;
            $this->rawdata             = [];
            $this->currentrole          = '';
        }

        if (isset($data['identifier'])) {
            $this->identifier = (string) $data['identifier'];
        }
        if (isset($data['givenName'])) {
            $this->givenName = (string) $data['givenName'];
        }
        if (isset($data['familyName'])) {
            $this->familyName = (string) $data['familyName'];
        }

        // Titel: bevorzugt "personalTitle", fallback "honorificPrefix"
        if (isset($data['personalTitle'])) {
            $this->honorificPrefix = (string) $data['personalTitle'];
        } elseif (isset($data['honorificPrefix'])) {
            $this->honorificPrefix = (string) $data['honorificPrefix'];
        }

        // Suffix: bevorzugt "personalTitleSuffix", fallback "honorificSuffix"
        if (isset($data['personalTitleSuffix'])) {
            $this->honorificSuffix = (string) $data['personalTitleSuffix'];
        } elseif (isset($data['honorificSuffix'])) {
            $this->honorificSuffix = (string) $data['honorificSuffix'];
        }

        if (isset($data['titleOfNobility'])) {
            $this->titleOfNobility = (string) $data['titleOfNobility'];
        }
        if (isset($data['pronoun'])) {
            $this->pronoun = (string) $data['pronoun'];
        }
        if (array_key_exists('email', $data)) {
            $this->email = $this->normalizeScalarOrStringArray($data['email']);
        }
        if (array_key_exists('telephone', $data)) {
            $this->telephone = $this->normalizeScalarOrStringArray($data['telephone']);
        }
        if (array_key_exists('fax', $data)) {
            $this->fax = $this->normalizeScalarOrStringArray($data['fax']);
        }
        if (isset($data['contacts'])) {
            $this->contacts = is_array($data['contacts']) ? $data['contacts'] : null;
        }
        if (isset($data['postid'])) {
            $this->postid = (int) $data['postid'];
        }

        // rawdata: alles, was nicht in die bekannten Felder gehört
        $usedKeys = [
            'identifier',
            'givenName',
            'familyName',
            'honorificPrefix',
            'honorificSuffix',
            'personalTitle',
            'personalTitleSuffix',
            'titleOfNobility',
            'pronoun',
            'email',
            'telephone',
            'contacts',
            'postid'
        ];

        $remaining = array_diff_key($data, array_flip($usedKeys));
        $this->rawdata = array_merge($this->rawdata, $remaining);
    }
    
    private function normalizeScalarOrStringArray(mixed $value): string|array|null {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $v = trim($value);
            return ($v === '') ? null : $v;
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $v) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $out[] = $v;
                }
            }

            if (empty($out)) {
                return null;
            }

            $out = array_values(array_unique($out));
            return $out;
        }

        // alles andere: als String versuchen
        $v = trim((string) $value);
        return ($v === '') ? null : $v;
    }
    /*
     * Personendaten als Array zurückliefern
     */
    public function toArray(): array {
        $data = [
            'identifier'       => $this->identifier,
            'givenName'        => $this->givenName,
            'familyName'       => $this->familyName,
            'honorificPrefix'  => $this->honorificPrefix,
            'honorificSuffix'  => $this->honorificSuffix,
            'titleOfNobility'  => $this->titleOfNobility,
            'pronoun'          => $this->pronoun,
            'email'            => $this->email,
            'telephone'        => $this->telephone,
            'fax'              => $this->fax,
            'contacts'         => $this->contacts,
            'postid'           => $this->postid,
        ];

        return array_merge($data, $this->rawdata);
    }
    
    
    /*
     * Config setzen
     */
    public function setConfig(?Config $config = null): void {
        $this->config = $config ?? new Config();
    }
    
    /*
     * Hole eine Person via Identifier von der API
     */
    public function getPersonbyAPI(string $identifier): bool {
        if (empty($this->config)) {
            $this->setConfig();
        }
        $api = new API($this->config);
        // Hole die Personendaten als Array über die API-Methode.
                
        $personData = $api->getPerson($identifier);

        if (empty($personData) || !is_array($personData)) {
            return false;
        }
        
        $this->populateFromData($personData);
        return true;
    }
    
    
    /*
     * Contact-Daten befüllen
     */
    public function reloadContacts(bool $loadorg = false): bool {
        if (empty($this->contacts) || !is_array($this->contacts)) {
            return false;
        }
        if (empty($this->config)) {
            $this->setConfig();
        }

        $api = new API($this->config);

        $personContacts = [];
        foreach ($this->contacts as $contact) {
            if (empty($contact) || !is_array($contact)) {
                continue;
            }

            /*
             * Wenn Contact schon "voll" ist (z.B. workplaces vorhanden),
             * dann nicht erneut per API laden.
             */
            if (!empty($contact['workplaces']) && is_array($contact['workplaces'])) {
                if ($loadorg) {
                    $contact = $this->enrichContactOrganization($api, $contact);
                }
                $personContacts[] = $contact;
                continue;
            }

            $contactIdentifier = $contact['identifier'] ?? '';                     
            if (!FaudirUtils::isValidContactId($contactIdentifier)) {
                /*
                 * Kein Identifier → wir können nicht nachladen.
                 * Contact so übernehmen, wie er ist.
                 */
                if ($loadorg) {
                    $contact = $this->enrichContactOrganization($api, $contact);
                }
                $personContacts[] = $contact;
                continue;
            }

            $contactData = $api->getContact($contactIdentifier);
            
       //     do_action('rrze.log.info', "FAUdir\Person (reloadContacts): Getting contact data for {$contactIdentifier}: ", $contactData);
            if (empty($contactData) || !is_array($contactData)) {
                continue;
            }
            $full = $contactData;
            if ($loadorg) {
                $full = $this->enrichContactOrganization($api, $full);
            }

            $personContacts[] = $full;
        }

        $this->contacts = $personContacts;

        return !empty($this->contacts);
    }
    
    /*
     * Helper-Funktion für die Org-Daten 
     */
    private function enrichContactOrganization(API $api, array $contact): array {
        $orgId = $contact['organization']['identifier'] ?? '';
        $orgId = is_string($orgId) ? trim($orgId) : '';
        if ($orgId === '') {
            return $contact;
        }

        $organizationData = $api->getOrgById($orgId);
        if (empty($organizationData) || !is_array($organizationData)) {
            return $contact;
        }

        if (!isset($contact['organization']) || !is_array($contact['organization'])) {
            $contact['organization'] = [];
        }

        $keys = [
            'address',
            'identifier',
            'longDescription',
            'name',
            'disambiguatingDescription',
            'parentOrganization',
            'subOrganization',
        ];

        foreach ($keys as $k) {
            if (isset($organizationData[$k])) {
                $contact['organization'][$k] = $organizationData[$k];
            }
        }

        return $contact;
    }
    
    
    /*
     * Get Workplaces of Person as Array
     */
    public function getWorkplaces(): ?array {
         // zuerst hole Primary Contact, falls vorhanden

        $contact = $this->getPrimaryContact();
        if ($contact) {
            return $contact->getWorkplaces();
                       
        }
        return null;          
    }
    
    /*
     * Get Phone Numbers for person
     * - if $person->telephone is set, use this.
     * - if its empty use the phones address from active primary contact
     * Cause a person can use more as one phone number, we result with an array
     */ 
    public function getPhone(): array {
        $vals = FaudirUtils::normalizeScalarOrArrayToList($this->telephone);

        if (!empty($vals)) {
            $out = [];
            foreach ($vals as $val) {
                if (FaudirUtils::isValidPhoneNumber($val)) {
                    $out[] = $val;
                }
            }
            return array_values(array_unique($out));
        }

        $workplaces = $this->getWorkplaces();
        if (empty($workplaces) || !is_array($workplaces)) {
            return [];
        }

        $out = [];
        foreach ($workplaces as $wdata) {
            if (!is_array($wdata) || empty($wdata['phones']) || !is_array($wdata['phones'])) {
                continue;
            }

            foreach ($wdata['phones'] as $val) {
                if (!is_string($val)) {
                    continue;
                }
                $val = trim($val);
                if ($val === '') {
                    continue;
                }
                if (FaudirUtils::isValidPhoneNumber($val)) {
                    $out[] = $val;
                }
            }
        }

        return array_values(array_unique($out));
    }
    
    /*
     * Get Fax Numbers for person
     * - if $person->fax is set, use this.
     * - if its empty use the phones address from active primary contact
     * Cause a person can use more as one phone number, we result with an array
     */ 
    public function getFax(): array {
        $vals = FaudirUtils::normalizeScalarOrArrayToList($this->fax);

        if (!empty($vals)) {
            $out = [];
            foreach ($vals as $val) {
                if (FaudirUtils::isValidPhoneNumber($val)) {
                    $out[] = $val;
                }
            }
            return array_values(array_unique($out));
        }

        $workplaces = $this->getWorkplaces();
        if (empty($workplaces) || !is_array($workplaces)) {
            return [];
        }

        $out = [];
        foreach ($workplaces as $wdata) {
            if (!is_array($wdata)) {
                continue;
            }

            // dein bisheriges Modell: 'fax' ist ein Array
            if (empty($wdata['fax']) || !is_array($wdata['fax'])) {
                continue;
            }

            foreach ($wdata['fax'] as $val) {
                if (!is_string($val)) {
                    continue;
                }
                $val = trim($val);
                if ($val === '') {
                    continue;
                }
                if (FaudirUtils::isValidPhoneNumber($val)) {
                    $out[] = $val;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /*
     * Get Email address for person
     * - if $person->email is set, use this.
     * - if its empty use the email address from active primary contact
     * Cause a person can use more as one mail adress, we result with an array
     */ 
    public function getEMail(): array {
        $vals = FaudirUtils::normalizeScalarOrArrayToList($this->email);

        if (!empty($vals)) {
            $out = [];
            foreach ($vals as $val) {
                if (FaudirUtils::isValidEmailAddress($val)) {
                    $out[] = $val;
                }
            }
            return array_values(array_unique($out));
        }

        $workplaces = $this->getWorkplaces();
        if (empty($workplaces) || !is_array($workplaces)) {
            return [];
        }

        $out = [];
        foreach ($workplaces as $wdata) {
            if (!is_array($wdata) || empty($wdata['mails']) || !is_array($wdata['mails'])) {
                continue;
            }

            foreach ($wdata['mails'] as $val) {
                if (!is_string($val)) {
                    continue;
                }
                $val = trim($val);
                if ($val === '') {
                    continue;
                }
                if (FaudirUtils::isValidEmailAddress($val)) {
                    $out[] = $val;
                }
            }
        }

        return array_values(array_unique($out));
    }
    
    
    

    /**
     * Erzeugt den vollständigen Anzeigenamen als HTML.
     *
     * @param bool $normalize Den vorangestellten akademischen Titel normalisieren.
     * @return string Ausgezeichneter Name oder leer, wenn Vor- und Nachname fehlen.
     */
    public function getDisplayName(bool $normalize = false): string {
        if (empty($this->givenName) && empty($this->familyName)) {
            return '';
        }

        $nameHtml = '';

        if (!empty($this->honorificPrefix)) {
            $displayPrefix = $this->honorificPrefix;
            $abbrTitleLong = '';

            if ($normalize) {
                $norm = \RRZE\FAUdir\FaudirUtils::normalizeAcademicTitle($this->honorificPrefix);
                $displayPrefix = $norm['visible_title_no_discipline'] ?? $this->honorificPrefix;
                $abbrTitleLong = $norm['label'] ?? '';
            } else {
                $abbrTitleLong = self::getAcademicTitleLongVersion($this->honorificPrefix);
            }

            if (!empty($abbrTitleLong)) {
                $nameHtml .= '<abbr title="' . esc_attr($abbrTitleLong) . '" itemprop="honorificPrefix">' . esc_html($displayPrefix) . '</abbr> ';
            } else {
                $nameHtml .= '<span itemprop="honorificPrefix">' . esc_html($displayPrefix) . '</span> ';
            }
        }

        if (!empty($this->givenName) && !empty($this->familyName)) {
            $nameHtml .= '<span class="namepart">';
        }

        if (!empty($this->givenName)) {
            $nameHtml .= '<span itemprop="givenName">' . esc_html($this->givenName) . '</span> ';
        }

        if (!empty($this->familyName)) {
            $nameHtml .= '<span itemprop="familyName">';
            if (!empty($this->titleOfNobility)) {
                $nameHtml .= esc_html($this->titleOfNobility) . ' ';
            }
            $nameHtml .= esc_html($this->familyName) . '</span>';
        }

        if (!empty($this->givenName) && !empty($this->familyName)) {
            $nameHtml .= '</span>';
        }

        return '<span class="displayname" itemprop="name">' . $this->appendHonorificSuffix($nameHtml, html: true) . '</span>';
    }

    /**
     * Hängt den nachgestellten Titel an, ohne vorhandene Klammern zu verschachteln.
     *
     * @param string $name Sichtbare Namensbestandteile als Text oder bereits maskiertes HTML.
     * @param bool $html Den Titel als HTML mit Schema.org-Auszeichnung ausgeben.
     * @return string Zusammengesetzter Name im gewählten Ausgabeformat.
     */
    private function appendHonorificSuffix(string $name, bool $html): string {
        $name = rtrim($name);
        $suffix = trim((string) $this->honorificSuffix);
        if ($suffix === '') {
            return $name;
        }

        $value = $html ? '<span itemprop="honorificSuffix">' . esc_html($suffix) . '</span>' : $suffix;
        if (preg_match('/\([^()]*\)/', $suffix)) {
            return $name . ($name === '' ? '' : ', ') . $value;
        }

        return $name . ($name === '' ? '' : ' ') . '(' . $value . ')';
    }
    
    /**
    * Liefert die Namensbestandteile als Plain-Text.
    */
   private function getDisplayNameParts(bool $normalize = false): array {
       $prefix = '';

       if (!empty($this->honorificPrefix)) {
           if ($normalize) {
               $norm = \RRZE\FAUdir\FaudirUtils::normalizeAcademicTitle($this->honorificPrefix);
               $prefix = (string) ($norm['visible_title_no_discipline'] ?? $this->honorificPrefix);
           } else {
               $prefix = (string) $this->honorificPrefix;
           }
       }

       return [
           'honorificPrefix' => $prefix,
           'givenName' => (string) ($this->givenName ?? ''),
           'titleOfNobility' => (string) ($this->titleOfNobility ?? ''),
           'familyName' => (string) ($this->familyName ?? ''),
           'honorificSuffix' => (string) ($this->honorificSuffix ?? ''),
       ];
   }
    /**
     * Liefert den vollständigen Anzeigenamen als Plain-Text.
     *
     * @param bool $normalize Den vorangestellten akademischen Titel normalisieren.
     * @return string Anzeigename mit automatisch gesetzten Trennzeichen.
     */
    public function getDisplayNameText(bool $normalize = false): string {
        $parts = $this->getDisplayNameParts($normalize);
        $chunks = [];

        if ($parts['honorificPrefix'] !== '') {
            $chunks[] = $parts['honorificPrefix'];
        }

        if ($parts['givenName'] !== '') {
            $chunks[] = $parts['givenName'];
        }

        $family = '';
        if ($parts['titleOfNobility'] !== '') {
            $family .= $parts['titleOfNobility'] . ' ';
        }
        if ($parts['familyName'] !== '') {
            $family .= $parts['familyName'];
        }
        $family = trim($family);

        if ($family !== '') {
            $chunks[] = $family;
        }

        return $this->appendHonorificSuffix(trim(implode(' ', $chunks)), html: false);
    }
    
    /**
     * Erzeugt die gewünschte HTML-Ausgabe des Namens abhängig von show_fields und optionalem Format.
     *
     * Regeln:
     * - Wenn "displayname" in show_fields gesetzt ist, wird der vollständige Name ausgegeben.
     * - Wenn zusätzlich ein Format gesetzt ist, wird dieses verwendet.
     * - Wenn "displayname" nicht gesetzt ist, werden nur die explizit angeforderten Teilfelder ausgegeben.
     *
     * Rückgabe immer als HTML.
     */
    public function getRenderedDisplayName(array $showFields = [], bool $normalize = false, string $format = ''): string {
        if (empty($this->givenName) && empty($this->familyName)) {
            return '';
        }

        $showFields = array_map('strtolower', array_map('trim', $showFields));

        if (in_array('displayname', $showFields, true)) {
            if ($format === '') {
                return $this->getDisplayName($normalize);
            }

            return $this->renderFormattedDisplayName($format, $normalize);
        }

        return $this->renderPartialDisplayName($showFields, $normalize);
    }    

    /**
    * Rendert den vollständigen Namen anhand eines Format-Strings.
    * Rückgabe immer als HTML.
    */
   private function renderFormattedDisplayName(string $format, bool $normalize = false): string {
       $parts = $this->getDisplayNameParts($normalize);

       $replacements = [
           '#givenName#' => esc_html($parts['givenName']),
           '#displayname#' => esc_html($this->getDisplayNameText($normalize)),
           '#familyName#' => esc_html($parts['familyName']),
           '#honorificPrefix#' => esc_html($parts['honorificPrefix']),
           '#honorificSuffix#' => esc_html($parts['honorificSuffix']),
           '#titleOfNobility#' => esc_html($parts['titleOfNobility']),
       ];

       $html = str_replace(array_keys($replacements), array_values($replacements), $format);

       return '<span class="displayname" itemprop="name">' . $html . '</span>';
   }

   /**
    * Rendert nur die in show_fields angeforderten Namensbestandteile als HTML.
    *
    * @param string[] $showFields Sichtbare Felder in Kleinschreibung.
    * @param bool $normalize Den vorangestellten akademischen Titel normalisieren.
    * @return string Ausgezeichneter Name oder leer, wenn keine Teile sichtbar sind.
    */
   private function renderPartialDisplayName(array $showFields = [], bool $normalize = false): string {
       $parts = $this->getDisplayNameParts($normalize);
       $htmlParts = [];

       if (in_array('honorificprefix', $showFields, true) && $parts['honorificPrefix'] !== '') {
           $abbrTitleLong = '';

           if (!empty($this->honorificPrefix) && !$normalize) {
               $abbrTitleLong = self::getAcademicTitleLongVersion($this->honorificPrefix);
           } elseif (!empty($this->honorificPrefix) && $normalize) {
               $norm = \RRZE\FAUdir\FaudirUtils::normalizeAcademicTitle($this->honorificPrefix);
               $abbrTitleLong = $norm['label'] ?? '';
           }

           if ($abbrTitleLong !== '') {
               $htmlParts[] = '<abbr title="' . esc_attr($abbrTitleLong) . '" itemprop="honorificPrefix">' . esc_html($parts['honorificPrefix']) . '</abbr>';
           } else {
               $htmlParts[] = '<span itemprop="honorificPrefix">' . esc_html($parts['honorificPrefix']) . '</span>';
           }
       }

       if (in_array('givenname', $showFields, true) && $parts['givenName'] !== '') {
           $htmlParts[] = '<span itemprop="givenName">' . esc_html($parts['givenName']) . '</span>';
       }

       $familyHtml = '';
       $hasFamilyPart = false;

       if (in_array('titleofnobility', $showFields, true) && $parts['titleOfNobility'] !== '') {
           $familyHtml .= esc_html($parts['titleOfNobility']);
           $hasFamilyPart = true;
       }

       if (in_array('familyname', $showFields, true) && $parts['familyName'] !== '') {
           if ($familyHtml !== '') {
               $familyHtml .= ' ';
           }
           $familyHtml .= esc_html($parts['familyName']);
           $hasFamilyPart = true;
       }

       if ($hasFamilyPart) {
           $htmlParts[] = '<span itemprop="familyName">' . $familyHtml . '</span>';
       }

       $nameHtml = implode(' ', $htmlParts);
       if (in_array('honorificsuffix', $showFields, true)) {
           $nameHtml = $this->appendHonorificSuffix($nameHtml, html: true);
       }

       return $nameHtml === '' ? '' : '<span class="displayname" itemprop="name">' . $nameHtml . '</span>';
   }
    
    /*
     * Create signature of a person
     */
    public function getSignature(): string {
        if (empty($this->givenName) && empty($this->familyName)) {
            return '';
        }
        
        $restricted_abbr = Constants::PERSON_SIGNATUR_SPERRLISTE;
        // Sperrliste (immer kleingeschrieben vergleichen)
        // gemäss: https://www.bundesverkehrsamt.online/verbotene-kennzeichen/
        
        $firstLetter = $middleLetter = $lastLetter = $res = '';
        
        if (!empty($this->givenName)) {
            $firstLetter = mb_substr($this->givenName, 0, 1, 'UTF-8'); 
            $res =  mb_strtoupper($firstLetter, 'UTF-8');
        }
        if (!empty($this->titleOfNobility)) {
            $middleLetter = mb_substr($this->titleOfNobility, 0, 1, 'UTF-8'); 
            $res .=  mb_strtolower($middleLetter, 'UTF-8');
        }
        if (!empty($this->familyName)) {          
            $lastLetter = mb_substr($this->familyName, 0, 1, 'UTF-8'); 
            $res .= mb_strtoupper($lastLetter, 'UTF-8');
        }

        // Prüfen gegen Sperrliste (case-insensitive)
        $resLower = mb_strtolower($res, 'UTF-8');
        if (in_array($resLower, $restricted_abbr, true)) {
             if ((!empty($this->familyName)) &&  (mb_strlen((string) $this->givenName, 'UTF-8') >=2)) {
                $addletter = mb_strtolower(mb_substr($this->familyName, 1, 1, 'UTF-8'),'UTF-8'); 
             } elseif ((!empty($this->givenName)) &&  (mb_strlen((string) $this->givenName, 'UTF-8') >=2)) {
                 $addletter = mb_strtolower(mb_substr($this->givenName, 1, 1, 'UTF-8'),'UTF-8'); 
             } else {
                 $addletter = ".";
             }
             $res .= $addletter;
        }
        
        return $res;        
    }  
    
    
    /*
     * Get Current Role if set
     */
    public function getCurrentRole(): string {
        return $this->currentrole;
    }
    
    /*
     * Setze aktuelle Role
     */
    public function setCurrentRole(string $role): bool {
         $role = $this->normalizeRoleString($role);
         
         if (!empty($role)) {
             $this->currentrole = $role;
             return true;
         }
         return false;
    }
    /*
     * Get Raw Data, Data that is not avaible as direct attribut of the object
     */
    public function getRawData(): array {
        return $this->rawdata;
    }
    
    /*
     * Get Post Id for a person
     */
    public function getPostId(): int {
        if (empty($this->config)) {
            $this->setConfig();
        }

        $post_type = (string) $this->config->get('person_post_type');

        $contact_posts = get_posts([
            'post_type'      => $post_type,
            'meta_key'       => 'person_id',
            'meta_value'     => $this->identifier,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);

        if (!empty($contact_posts)) {
            $postid = (int) $contact_posts[0];

            if (class_exists('\RRZE\Multilang\Helper')) {
                $lookforid = \RRZE\Multilang\Helper::getPostIdTranslation($postid);
                if (!empty($lookforid)) {
                    $postid = (int) $lookforid;
                }
            }

            $this->postid = $postid;
            return $postid;
        }

        return 0;
    }
    
    
    /**
     * Resolve the profile link using the current site's canonical link preference.
     *
     * @param bool $fallbackfaudir Whether to link to the public directory if no local URL exists.
     * @return string Profile URL, or an empty string when no link is available.
     */
    public function getTargetURL(bool $fallbackfaudir = true): string {
        if ($this->config === null) {
            $this->setConfig();
        }

        $postId = $this->postid ?: $this->getPostId();
        if ($postId > 0) {
            $url = SeoCompatibility::profileUrl($postId, (bool) $this->config->get('redirect_to_canonicals'));
            if ($url !== '') {
                return $url;
            }
        }

        return $fallbackfaudir ? $this->config->get('faudir-url') . 'public/person/' . $this->identifier : '';
    }

    /*
     * Get Content from custom post
     */
    public function getContent(): string {
        $postid = 0;

        if (!empty($this->postid)) {
            $postid = (int) $this->postid;
        } else {
            $postid = (int) $this->getPostId();
        }
        if ($postid <= 0) {
            return '';
        }
        
           // Preview/Ajax/Shortcode-Kontext: wenn globaler Post gesetzt ist, den nehmen.
        if (is_preview()) {
            $autosave = wp_get_post_autosave($postid);
            if ($autosave instanceof \WP_Post && $autosave->post_parent === $postid) {
                return (string) $autosave->post_content;
            }
        }
       
        $content = (string) get_post_field('post_content', $postid);

        return $content;
  
    }
    
    
    /*
     * Get teasertext
     */       
    public function getTeasertext(): string {       
        if (empty($this->postid)) {
            $postid = $this->getPostId();
        } else {
            $postid = $this->postid;
        }
        if ($postid !== 0) {
            
             $current_post  = get_post($postid);
             $excerpt       = isset($current_post->post_excerpt) ? $current_post->post_excerpt : '';

            return $excerpt;
        }
                       
        return '';                       
    }
    
    /**
     * Render a portrait or the configured initials placeholder.
     *
     * @param string      $css_classes      Extra CSS classes for the figure.
     * @param bool|null   $signature        Allow initials when the photo is missing.
     * @param bool|null   $figcaption       Show the attachment caption.
     * @param bool|null   $displaycopyright Show the photo credit in the caption.
     * @param string|null $link_url         Optional link around the figure.
     * @return string Figure markup, or an empty string if no image can be displayed.
     */
    public function getImage(string $css_classes = '', ?bool $signature = null, ?bool $figcaption = null, ?bool $displaycopyright = null, ?string $link_url = null): string {
        return $this->getImageData($css_classes, $signature, $figcaption, $displaycopyright, $link_url)['html'];
    }

    /**
     * Resolve the visible image and its metadata URL from the same WordPress attachment.
     *
     * @param string      $css_classes      Extra CSS classes for the figure.
     * @param bool|null   $signature        Allow initials when the photo is missing.
     * @param bool|null   $figcaption       Show the attachment caption.
     * @param bool|null   $displaycopyright Show the photo credit in the caption.
     * @param string|null $link_url         Optional link around the figure.
     * @return array{html: string, url: string} The URL is empty for initials or missing images.
     */
    public function getImageData(string $css_classes = '', ?bool $signature = null, ?bool $figcaption = null, ?bool $displaycopyright = null, ?string $link_url = null): array {
        $postid = !empty($this->postid) ? $this->postid : $this->getPostId();

        // Link-URL validieren
        $valid_link_url = null;
        if (is_string($link_url)) {
            $link_url = trim($link_url);
            if ($link_url !== '' && filter_var($link_url, FILTER_VALIDATE_URL)) {
                $valid_link_url = $link_url;
            }
        }
    
        if (empty($this->config)) {
                $this->setConfig();
        }
        $opt = $this->config->getOptions();        
        $visible_copyrightmeta      = filter_var($opt['default_visible_copyrightmeta']    ?? true, FILTER_VALIDATE_BOOLEAN);
        $visible_bildunterschrift   = filter_var($opt['default_visible_bildunterschrift'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $placeholder_with_sign      = filter_var($opt['default_placeholder_image_with_signature'] ?? true, FILTER_VALIDATE_BOOLEAN);
        
        // Wenn Argumente nicht gesetzt wurden, auf Optionen zurückfallen
        if ($figcaption === null) {
            $figcaption = $visible_bildunterschrift;
        }
        if ($displaycopyright === null) {
            $displaycopyright = $visible_copyrightmeta;
        }
        if ($signature === null) {
            $signature = $placeholder_with_sign;
        }
        
        if ($postid !== 0) {
           $thumb_id = get_post_thumbnail_id($postid);
           $img_src  = $thumb_id ? wp_get_attachment_image_src($thumb_id, 'full') : false;

           $src = esc_url_raw((string) ($img_src[0] ?? ''), ['http', 'https']);
           if ($src !== '') {
               $width  = $img_src[1];
               $height = $img_src[2];

               // srcset / sizes
               $srcset = wp_get_attachment_image_srcset($thumb_id, 'full');
               $sizes  = wp_get_attachment_image_sizes($thumb_id, 'full');

               // ALT-Text: zuerst echtes Anhangs-ALT, sonst Signatur
               $alt = (string) get_post_meta($thumb_id, '_wp_attachment_image_alt', true);
               if ($alt === '') {
                   $alt = (string) $this->getSignature();
               }
   

               // Caption-Quelle: 1) Meta 'caption' (falls es bei dir existiert), 2) Attachment-Caption
               $captionText = '';
               if ($figcaption) {
                   $captionMeta = get_post_meta($thumb_id, 'caption', true);
                   if (is_string($captionMeta) && $captionMeta !== '') {
                       $captionText = $captionMeta;
                   } else {
                       $captionText = (string) wp_get_attachment_caption($thumb_id);
                   }
               }
 
 
               // EXIF/Meta → Copyright oder Credit
               $meta = wp_get_attachment_metadata($thumb_id);
               $copyrightText = '';
               $schemaMeta = [];
               
               if (is_array($meta) && !empty($meta['image_meta'])) {
                    $imeta = (array) $meta['image_meta'];
                    if (!empty($imeta['copyright'])) {
                        $copyrightText = trim((string) $imeta['copyright']);
                        $schemaMeta['copyrightNotice'] = $copyrightText;
                    } elseif (!empty($imeta['credit'])) {
                        $copyrightText = trim((string) $imeta['credit']);
                    }
                    
                    // name (IPTC/EXIF title)
                    if (!empty($imeta['title'])) {
                        $schemaMeta['name'] = (string) $imeta['title'];
                    }

                    // creditText
                    if (!empty($imeta['credit'])) {
                        $schemaMeta['creditText'] = (string) $imeta['credit'];
                    }  

                    // dateCreated (UNIX → ISO 8601)
                    if (!empty($imeta['created_timestamp']) && ctype_digit((string) $imeta['created_timestamp'])) {
                        $schemaMeta['dateCreated'] = gmdate('c', (int) $imeta['created_timestamp']);
                    }

                    // keywords (Array → kommagetrennt)
                    if (!empty($imeta['keywords']) && is_array($imeta['keywords'])) {
                        // Du kannst auch mehrere <meta itemprop="keywords"> schreiben; hier kommagetrennt:
                        $schemaMeta['keywords'] = implode(', ', array_filter(array_map('trim', $imeta['keywords'])));
                    }
                   
               }

               if ($copyrightText !== '') {
                    Filters::pushCopyright($copyrightText, $thumb_id);
               }
                
               // HTML zusammenbauen
               $html  = '<figure itemprop="image" itemscope itemtype="https://schema.org/ImageObject"';
               if (!empty($css_classes)) {
                   $html .= ' class="' . esc_attr($css_classes) . '"';
               }
                $html .= '>';

                $html .= '<link itemprop="url" href="' . esc_url($src) . '">';
                $html .= '<img src="' . esc_url($src) . '" ';
                if ($alt !== '') {
                    $html .= 'alt="' . esc_attr($alt) . '" ';
                }
                $html .= 'width="' . esc_attr($width) . '" ';
                $html .= 'height="' . esc_attr($height) . '" ';
                if ($srcset) {
                    $html .= 'srcset="' . esc_attr($srcset) . '" ';
                }
                if ($sizes) {
                    $html .= 'sizes="' . esc_attr($sizes) . '" ';
                }
                $html .= 'itemprop="contentUrl">';

                $html .= '<meta itemprop="width" content="' . esc_attr($width) . '">';
                $html .= '<meta itemprop="height" content="' . esc_attr($height) . '">';
                foreach ($schemaMeta as $prop => $val) {
                    if ($val === '' || $val === null) { continue; }
                    $html .= '<meta itemprop="' . esc_attr($prop) . '" content="' . esc_attr((string) $val) . '">';
                }
               
              

               // Figcaption nur wenn gewünscht + Inhalt vorhanden
                if ($figcaption && ($captionText !== '' || ($displaycopyright && $copyrightText !== ''))) {
                    $html .= '<figcaption>';
                    if ($captionText !== '') {
                        $html .= '<p itemprop="caption">' . esc_html($captionText) . '</p>';
                       
                    }
                    // Sichtbare Copyright-Info nur wenn gewünscht
                    if ($displaycopyright && $copyrightText !== '') {
                        $html .= '<p class="image-copyright">' . esc_html($copyrightText) . '</p>';
                    }
                    $html .= '</figcaption>';
                }
                

               $html .= '</figure>';
                if ($valid_link_url !== null) {
                    $html = '<a href="' . esc_url($valid_link_url) . '">' . $html . '</a>';
                }
               return ['html' => $html, 'url' => $src];
           }
       }

       // Fallback: Text-Signatur (ohne Bild)
       if ($signature) {
           $alt  = $this->getSignature();
           $html = '<figure';
           $css_classes = trim($css_classes . ' signature');
           $html .= ' class="' . esc_attr($css_classes) . '">';
           $html .= '<span class="text">' . esc_html($alt) . '</span>';
           $html .= '</figure>';
           
            if ($valid_link_url !== null) {
                $html = '<a href="' . esc_url($valid_link_url) . '">' . $html . '</a>';
            }

           return ['html' => $html, 'url' => ''];
       }

       return ['html' => '', 'url' => ''];
    }

    
   /*
    * Liefert den Contacteintrag zurück, der auf einen Role-FUnktionsstring matcht
    */
    public function getContactByRole(string $role = '', bool $fallback = true, bool $partial = true): ?Contact {
        if (empty($this->contacts) || !is_array($this->contacts)) {
            return null;
        }

        $role = $this->normalizeRoleString($role);
        if ($role === '') {
            if ($fallback) {
                return $this->getFirstContactOrNull();
            }
            return null;
        }

        // Wenn nur ein Contact vorhanden ist → optional Fallback
        if (count($this->contacts) === 1) {
            if ($fallback) {
                return $this->getFirstContactOrNull();
            }
            return null;
        }

        // Komma-separierte Rollen in Eingabe-Reihenfolge auswerten
        $needles = $this->splitAndNormalizeRoles($role);
        if (empty($needles)) {
            if ($fallback) {
                return $this->getFirstContactOrNull();
            }
            return null;
        }

        foreach ($needles as $needle) {
            foreach ($this->contacts as $contactData) {
                if (empty($contactData) || !is_array($contactData)) {
                    continue;
                }

                $contact = new Contact($contactData);

                $labels = $contact->getAllFunctionLabels();
                if (empty($labels) || !is_array($labels)) {
                    continue;
                }

                foreach ($labels as $labelString) {
                    $hay = $this->normalizeRoleString((string) $labelString);
                    if ($hay === '') {
                        continue;
                    }

                    if ($partial) {
                        if (strpos($hay, $needle) !== false) {
                            return $contact;
                        }
                    } else {
                        if ($hay === $needle) {
                            return $contact;
                        }
                    }
                }
            }
        }

        if ($fallback) {
            return $this->getFirstContactOrNull();
        }

        return null;
    }

    /**
     * Hilfsfunktion: trim + (mb_)strtolower + Tags entfernen
     */
   private function normalizeRoleString(string $s): string {
        $s = trim(wp_strip_all_tags($s));
        if ($s === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($s, 'UTF-8');
        }

        return strtolower($s);
    }

    private function splitAndNormalizeRoles(string $csv): array {
        $csv = trim($csv);
        if ($csv === '') {
            return [];
        }

        $parts = preg_split('/\s*,\s*/u', $csv, -1, PREG_SPLIT_NO_EMPTY);
        if (empty($parts) || !is_array($parts)) {
            return [];
        }

        $out = [];
        foreach ($parts as $p) {
            $p = $this->normalizeRoleString((string) $p);
            if ($p !== '') {
                $out[] = $p;
            }
        }

        // Duplikate entfernen, Reihenfolge behalten
        $uniq = [];
        $seen = [];
        foreach ($out as $p) {
            if (!isset($seen[$p])) {
                $seen[$p] = true;
                $uniq[] = $p;
            }
        }

        return $uniq;
    }
    
    private function getFirstContactOrNull(): ?Contact {
        $first = $this->contacts[0] ?? null;
        if (empty($first) || !is_array($first)) {
            return null;
        }
        return new Contact($first);
    }
    
    
    
    /*
     * Liefert den Contact-Eintrag zurück, der entweder im Backend definiert
     *  wurde als Primärer, den spezifischnen zu eine Role oder als Fallback
     * den erst möglichen  
     */
    public function getPrimaryContact(string $role = ''): ?Contact {
        if (empty($this->contacts) || !is_array($this->contacts)) {
            return null;
        }
        $currentrole = '';
        if (empty($role)) {
            $currentrole = $this->getCurrentRole();
            $role = $currentrole;
        } 
        // Wenn Role übergeben wurde: NICHT cachen, sondern gezielt suchen
        $role = $this->normalizeRoleString($role);
        if ($role !== '') {
            $roleContact = $this->getContactByRole($role, false, true);
            if ($roleContact instanceof Contact) {
                if (!empty($currentrole) || ($role !== $currentrole)) {
                    $this->setCurrentRole($role); 
                }
                return $roleContact;
            }
            // wenn Role gesucht aber nicht gefunden → Fallback auf "normalen" Primary
            // (optional: hier auch null zurückgeben; ich bleibe bei fallback)
        }

        // Cache nur für "ohne role"
        if ($this->primary_contact instanceof Contact) {
            return $this->primary_contact;
        }

        // Nur ein Contact → fertig
        if (count($this->contacts) === 1) {
            $this->primary_contact = $this->getFirstContactOrNull();
            return $this->primary_contact;
        }

        // CPT: displayed_contacts Index holen
        $postId = !empty($this->postid) ? (int) $this->postid : (int) $this->getPostId();
        if ($postId > 0) {
            $idx = get_post_meta($postId, 'displayed_contacts', true);

            // Downward compatibility: alte Werte/Arrays → 0
            if (is_array($idx) || $idx === '' || $idx === null) {
                $idx = 0;
            }

            $idx = (int) $idx;
            if (isset($this->contacts[$idx]) && is_array($this->contacts[$idx])) {
                $this->primary_contact = new Contact($this->contacts[$idx]);
                return $this->primary_contact;
            }
        }

        // Default-Fallback: erster Contact
        $this->primary_contact = $this->getFirstContactOrNull();
        return $this->primary_contact;
    }
    
 
    
    /**
    * Liefert die Langform (lokalisierte Bezeichnung) eines akademischen Titels
    * anhand der in der Config gepflegten Präfix-Tabelle.
    * Optionale Eingaben: keine.
    * Rückgabe: string (übersetzte Langbezeichnung) oder '' wenn unbekannt.
    */
   private static function getAcademicTitleLongVersion(string $prefix): string {
       // Normalisieren/zuordnen (nutzt intern die Config-Mapping-Tabelle + Aliase)
       $norm = \RRZE\FAUdir\FaudirUtils::normalizeAcademicTitle($prefix);

       // Wenn in der Config gefunden, die dort gepflegte Langbezeichnung zurückgeben
       if (!empty($norm['label'])) {
           return (string) $norm['label'];
       }

       return '';
   }

    
    /*
     * Get a random identifier; Used for aria-labelledby if more entries 
     * of the same person is displayed on the same page
     */
    public function getRandomId(string $prefix = ''): string {
        $res = '';        
        if (!empty($prefix)) {
            $res = esc_attr($prefix);
        }
        $only_numbers = filter_var($this->identifier, FILTER_SANITIZE_NUMBER_INT);
        $res .= $only_numbers.'-'.wp_rand(1000,5000);
        
        return $res;
    }
    
    
}
