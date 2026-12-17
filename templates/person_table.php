<?php
// Template file for RRZE FAUDIR

use RRZE\FAUdir\FaudirUtils;
use RRZE\FAUdir\Person;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (empty($persons) && !$this->config->get('show_error_message')) {
    return;
}
?>
<div class="faudir">
    <?php
    
    $available_fields = $this->config->getFieldsByFormat('table');
    $normalize_titles = $this->config->get('default_normalize_honorificPrefix');

    $displayorder = $this->config->get('default_display_order');
    if (!empty($displayorder) && !empty($displayorder['table']) && is_array($displayorder['table'])) {
        $reihenfolge = $displayorder['table'];
    } else {
        $reihenfolge = ['image', 'displayname', 'jobTitle', 'phone', 'fax', 'email', 'url', 'socialmedia'];
    }

    $ordered_keys = array_merge(
        array_intersect($reihenfolge, array_keys($available_fields)),
        array_diff(array_keys($available_fields), $reihenfolge)
    );

    $lang = FaudirUtils::getLang();
    $show_fields_lower = array_map('strtolower', $show_fields);
    $useGroupedTable = !FaudirUtils::isClassicFauTheme();
    if ($useGroupedTable) {
        $groupedRows = [];
        // The name renderer combines selected parts into a single, optionally linked name.
        $nameParts = ['honorificprefix', 'honorificsuffix', 'givenname', 'titleofnobility', 'familyname'];
        if (array_intersect($show_fields_lower, $nameParts)) {
            $show_fields_lower = array_diff($show_fields_lower, $nameParts);
            $show_fields_lower[] = 'displayname';
        }
    }
    ?>
    <div class="faudir-table-container">
        <?php if (!$useGroupedTable) : ?>
            <table class="format-table">
                <tbody>
        <?php endif; ?>
        <?php
                    foreach ($persons as $persondata) {
                        if (empty($persondata) || isset($persondata['error'])) {
                            if (!$this->config->get('show_error_message')) {
                                continue;
                            }

                            $message = $persondata['message'] ?? __('No contact entry could be found.', 'rrze-faudir');
                            if ($useGroupedTable) {
                                $groupedRows[] = ['error' => $message];
                            } else {
                                ?>
                                <tr>
                                    <td colspan="<?php echo esc_attr((string) count($ordered_keys)); ?>" class="faudir-error">
                                        <?php echo esc_html($message); ?>
                                    </td>
                                </tr>
                                <?php
                            }
                            continue;
                        }

                        if ($useGroupedTable) {
                            $row = [];
                        } else {
                            $output = '<tr itemscope itemtype="https://schema.org/Person">';
                        }
                        $person = new Person($persondata);
                        $person->setConfig($this->config);
                        $formatstring = '';
                        if (!empty($format_displayname)) {
                            $formatstring = $format_displayname;
                        }
                        $displayname = $person->getRenderedDisplayName($show_fields, $normalize_titles, $formatstring);
                        
                           
                        if (!empty($url)) {
                            $final_url = $url;
                        } else {
                            $final_url = $person->getTargetURL($this->config->get('fallback_link_faudir'));
                        }
                        $contact = $person->getPrimaryContact($role);
                        $workplaces = [];
                        if (!empty($contact)) { 
                            $workplaces = $contact->getWorkplaces();                    
                        }
                                               
                         


                        foreach ($ordered_keys as $key) {
                            $key_lower = strtolower($key);
                            if (!in_array($key_lower, $show_fields_lower, true)) {
                                continue;
                            }
                            if ($key_lower === 'link') {
                                continue;
                            }    
                            $value = '';
                            if ($key_lower === 'displayname')  {
                                if ($displayname) {
                                    if (!empty($final_url) && in_array('link', $show_fields_lower, true)) {
                                         $value .= '<a itemprop="url" href="'.esc_url($final_url).'">';     
                                    }
                                    $value .= $displayname;
                                    if (!empty($final_url) && in_array('link', $show_fields_lower, true)) {
                                         $value .= '</a>';
                                    }
                                }     

                            } elseif ($key_lower === 'familyname') {    
                                if (!empty($person->titleOfNobility))  { 
                                    $value = $person->titleOfNobility.' ';
                                }
                                $value .= esc_html((string) $person->familyName);
                            } elseif ($key_lower === 'givenname') {    
                                $value = esc_html((string) $person->givenName);
                            } elseif ($key_lower === 'honorificprefix') {    
                                $value = esc_html((string) $person->honorificPrefix);  
                            } elseif ($key_lower === 'honorificsuffix') {    
                                $value = esc_html((string) $person->honorificSuffix);            
                            } elseif (!empty($contact) && $key_lower === 'jobtitle') {
                                $jobtitleformat = '#functionlabel#';
                                if (!empty($this->config->get('jobtitle_format'))) {
                                    $jobtitleformat = $this->config->get('jobtitle_format');
                                }                           
                                $value = $contact->getJobTitle($lang,$jobtitleformat);
                            } elseif (($key_lower === 'socialmedia') || ($key_lower === 'socials')) { 
                                if (!empty($contact)) {
                                    $some = $contact->getSocialMedia(
                                        'span',
                                        context: $person->getDisplayNameText('false')
                                    );
                                    $value = $some;
                                }
                            } elseif ($key_lower === 'room') {
                                foreach ($workplaces as $workplace) {
                                    $room = $workplace['room'] ?? '';
                                    if (!is_scalar($room) || (string) $room === '') {
                                        continue;
                                    }
                                    $value .= '<span class="value icon"><span class="screen-reader-text">'
                                        . esc_html__('Room', 'rrze-faudir') . ': </span><span class="texticon room">'
                                        . esc_html((string) $room) . '</span></span>';
                                }

                            } elseif ($key_lower === 'email')  {     
                                    $wval = '';           
                                    $mailadresses= $person->getEMail();
                                    foreach ($mailadresses as $mail) {
                                        if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                                            $formattedValue = '<a itemprop="email" href="mailto:' . esc_attr($mail) . '">' . esc_html($mail) . '</a>';
                                            $wval .= '<span class="icon"><span class="screen-reader-text">'.__('Email','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                        }                 
                                    }

                                $value = $wval;
                            } elseif ($key_lower === 'phone')  {     
                               $phonenumbers = $person->getPhone();
                                $wval = '';                                    
                                foreach ($phonenumbers as $phone) {
                                    $formattedPhone = FaudirUtils::format_phone_number($phone);
                                    $cleanTel = preg_replace('/[^\+\d]/', '', $phone);
                                    $formattedValue = '<a itemprop="telephone" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                                    $wval .= '<span class="value icon"><span class="screen-reader-text">'.__('Phone','rrze-faudir').': </span>'.$formattedValue.'</span>';

                                }
                                $value = $wval;      

                            } elseif ($key_lower === 'organization')  {    
                                if (!empty($contact)) {
                                    $value = $contact->getOrganizationName($lang);
                                }

                            } elseif (!empty($workplaces) && $key_lower === 'fax')  {     
                                        $wval = '';
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['fax'])) {
                                                $formattedPhone = FaudirUtils::format_phone_number($wdata['fax']);
                                                $cleanTel = preg_replace('/[^\+\d]/', '', $wdata['fax']);

                                                $formattedValue = '<a itemprop="faxNumber" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                                                $wval .= '<span class="value icon"><span class="screen-reader-text">'.__('Fax','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                            }
                                        }
                                        $value = $wval;      

                            } elseif (!empty($workplaces) && $key_lower === 'url')  {      
                                    $wval = '';
                                    foreach ($workplaces as $w => $wdata) {
                                        if (!empty($wdata['url'])) {
                                            $displayValue = preg_replace('/^https?:\/\//i', '', $wdata['url']);     
                                            $formattedValue = '<a href="' . esc_url($wdata['url']) . '" itemprop="url">' . esc_html($displayValue) . '</a>';
                                            $wval .= '<span class="value icon"><span class="screen-reader-text">'.__('URL','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                        }
                                    }
                                    $value = $wval;      

                            } elseif ($key_lower === 'image')  {      
                                $value = $person->getImage();

                            } elseif ($key_lower === 'teasertext')  {     
                                $wval = $person->getTeasertext($lang);
                                if (!empty($wval)) {
                                    $value = wp_kses_post($wval);
                                }
                            } elseif (!empty($workplaces) && ($key_lower === 'floor')) {
                                    $wval = '';
                                    foreach ($workplaces as $w => $wdata) {
                                        if (!empty($wdata['floor'])) {
                                            $formattedValue = '<span class="texticon floor">' . esc_html($wdata['floor']) . '</span>';
                                            $wval .= '<span class="value icon"><span class="screen-reader-text">'.__('Floor','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                        }
                                    }
                                    $value = $wval;      


                            } elseif ($key_lower === 'address')  {     
                                if (!empty($workplaces) && !empty($contact)) {
                                    $wval = '';
                                    // In the grouped contact cell room and floor already have dedicated fields.
                                    $room = !$useGroupedTable && in_array('room', $show_fields_lower, true);
                                    $floor = !$useGroupedTable && in_array('floor', $show_fields_lower, true);

                                    $seen = [];
                                    foreach ($workplaces as $wdata) {
                                        $html = (string) $contact->getAddressByWorkplace($wdata, false, $lang, $room, $floor);
                                        if ($html === '') {
                                            continue;
                                        }

                                        $dedupe_key = strtolower(
                                            preg_replace(
                                                '/\s+/u',
                                                ' ',
                                                trim(wp_strip_all_tags(html_entity_decode($html)))
                                            )
                                        );

                                        if ($dedupe_key === '') {
                                            continue;
                                        }

                                        if (!isset($seen[$dedupe_key])) {
                                            $seen[$dedupe_key] = true;
                                            $wval .= $html;
                                        }
                                    }

                                    $value = $wval;    
                                }
                            } elseif (!empty($workplaces) && $key_lower === 'street')  {        
                                        $wval = '';
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['street'])) {
                                                $wval .= '<span class="street"><span class="screen-reader-text">'.__('Street','rrze-faudir').': </span>'.esc_html($wdata['street']).'</span>';
                                            }
                                        }
                                        $value = $wval;      

                            } elseif (!empty($workplaces) && $key_lower === 'zip')  {   
                                        $wval = '';
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['zip'])) {
                                                $wval .= '<span class="zip"><span class="screen-reader-text">'.__('Postal code','rrze-faudir').': </span>'.esc_html($wdata['zip']).'</span>';
                                            }
                                        }
                                        $value = $wval;      

                            } elseif (!empty($workplaces) && $key_lower === 'city')  {        
                                        $wval = '';
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['city'])) {
                                                $wval .= '<span class="city"><span class="screen-reader-text">'.__('City','rrze-faudir').': </span>'.esc_html($wdata['city']).'</span>';
                                            }
                                        }
                                        $value = $wval;      

                            } elseif (!empty($workplaces) && $key_lower === 'faumap')  {     
                                        $faumap = '';
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['faumap'])) {
                                                if (preg_match('/^https?:\/\/karte\.fau\.de/i', $wdata['faumap'])) {
                                                    $formattedValue = '<a href="' . esc_url($wdata['faumap']) . '" itemprop="url">' . __('FAU Map', 'rrze-faudir') . '</a>';
                                                    $faumap .= '<span class="icon faumap">'.__('Map','rrze-faudir').': '.$formattedValue.'</span>';
                                                }
                                            }
                                        }
                                        $value = $faumap;

                            } elseif (!empty($workplaces) && $key_lower === 'officehours')  {  
                                        $hours = '';
                                        $showmap = false;
                                        if (in_array('faumap', $show_fields)) {
                                            $showmap = true;
                                        }
                                        $showroomfloor = false;
                                        if ((in_array('room', $show_fields) )   && (in_array('floor', $show_fields) )) {
                                            $showroomfloor = true;
                                        }
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['officeHours'])) { 
                                                $hours .= $contact->getConsultationsHours($wdata, 'officeHours', true, $lang, $showroomfloor, $showmap);
                                            }                                     
                                        } 
                                        $value = $hours;

                            } elseif (!empty($workplaces) && $key_lower === 'consultationhours')  {             
                                        $hours = '';
                                        $showmap = false;
                                        if (in_array('faumap', $show_fields)) {
                                            $showmap = true;
                                        }
                                        $showroomfloor = false;
                                        if ((in_array('room', $show_fields) )  && (in_array('floor', $show_fields) )) {
                                            $showroomfloor = true;
                                        }
                                        foreach ($workplaces as $w => $wdata) {
                                            if (!empty($wdata['consultationHours'])) {
                                                $hours .= $contact->getConsultationsHours($wdata, 'consultationHours', true, $lang, $showroomfloor, $showmap);
                                            }
                                            $hours .= $contact->getConsultationbyAggreement($wdata);
                                        }
                                        $value = $hours;

                            }

                            if ($useGroupedTable) {
                                if (trim((string) $value) !== '') {
                                    $group = in_array($key_lower, ['image', 'displayname', 'jobtitle', 'organization'], true)
                                        ? 'person' : 'contact';
                                    $row[$group][$key_lower] = $key_lower === 'jobtitle' ? esc_html($value) : $value;
                                }
                                continue;
                            }
                            $output .= '<td class="faudir-'.esc_attr($key_lower).'">';
                            $output .= $value;
                            $output .= '</td>';
                        }

                        if ($useGroupedTable) {
                            if ($row) {
                                $groupedRows[] = $row;
                            }
                        } else {
                            echo $output . '</tr>';
                        }
                    }
        ?>
        <?php if ($useGroupedTable) : ?>
            <?php echo $this->render('person_table_grouped', ['rows' => $groupedRows]); ?>
        <?php else : ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>