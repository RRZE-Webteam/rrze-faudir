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
    $normalize_titles = $this->config->get('default_normalize_honorificPrefix');
    $lang = FaudirUtils::getLang();
    $formatstring = $format_displayname ?? '';

    if (!empty($persons)) {
        // Only the singular profile renderer supplies a verified local post ID.
        $profile = null;
        if (($profile_post_id ?? 0) > 0 && count($persons) === 1) {
            $persondata = reset($persons);
            if (!empty($persondata['identifier']) && !isset($persondata['error'])) {
                $persondata['postid'] = $profile_post_id;
                $profile = new Person($persondata);
            }
        }
        $profile_name = $profile?->getRenderedDisplayName($show_fields, $normalize_titles, $formatstring);
        $is_profile_page = trim(wp_strip_all_tags($profile_name ?? '')) !== '';
        ?>
        <div class="format-page"<?php if ($is_profile_page) { ?> itemscope itemtype="https://schema.org/ProfilePage"<?php } ?>>
        <?php foreach ($persons as $persondata) {
            if (isset($persondata['error'])) {
                if ($this->config->get('show_error_message')) {
                    ?>
                    <div class="faudir-error">
                        <?php echo esc_html($persondata['message']); ?>
                    </div>
                    <?php
                }
                continue;
            }

            if (empty($persondata)) {
                continue;
            }

            $person = $profile ?? new Person($persondata);
            $person->setConfig($this->config);
            $displayname = $profile_name ?? $person->getRenderedDisplayName($show_fields, $normalize_titles, $formatstring);

            if (!empty($url) && ($url !== '#')) {
                $final_url = $url;
            } elseif ($url == '#') {
                $final_url = '';
            } else {
                $final_url = $person->getTargetURL($this->config->get('fallback_link_faudir'));
            }


            $contact = $person->getPrimaryContact($role);

            $workplaces = [];
            if (!empty($contact)) { 
                $workplaces = $contact->getWorkplaces();                    
            }
            $aria_id = $this->getSectionTitleId($displayname);
            $image = in_array('image', $show_fields, true) ? $person->getImageData(signature: false) : null;
            $imageSection = !empty($image['html']) ? '<div class="profile-image-section">' . $image['html'] . '</div>' : '';
            $portraitLayout = !empty($use_profile_portrait) && $imageSection !== '';
            // The full-width heading precedes the floated portrait on narrow Elemental profiles.
            $imageAfterHeader = $portraitLayout && FaudirUtils::isFauElemental();
            ?>
            <?php if ($is_profile_page && !empty($image['url'])) { ?>
                <link itemprop="primaryImageOfPage" href="<?php echo esc_url($image['url']); ?>">
            <?php } ?>
            <section class="format-page-container<?php echo $portraitLayout ? ' is-portrait-layout' : ''; ?>"<?php if ($aria_id !== '') { ?> aria-labelledby="<?php echo esc_attr($aria_id); ?>"<?php } ?><?php if ($is_profile_page) { ?> itemprop="mainEntity"<?php } ?> itemscope itemtype="https://schema.org/Person">
                <?php if (!$imageAfterHeader) {
                    echo $imageSection;
                } ?>
                <header class="profile-header">
                   <?php 
                    if ($aria_id !== '') {
                        $value = '';
                        if (!empty($final_url) && in_array('link', $show_fields, true)) {
                            $value .= '<a itemprop="url" href="'.esc_url($final_url).'">';     
                        }
                        $value .= $displayname;
                        if (!empty($final_url) && in_array('link', $show_fields, true)) {
                            $value .= '</a>';
                        }                        
                        echo '<h1 id="'.esc_attr($aria_id).'">'.$value.'</h1>';
                    }
                    if (!empty($contact) && in_array('organization', $show_fields, true)) {
                        $organization = $contact->getOrganizationName($lang);
                        if (trim(wp_strip_all_tags($organization ?? '')) !== '') {
                            echo '<p class="organisation_name" itemprop="worksFor" itemscope itemtype="https://schema.org/Organization">' . $organization . '</p>';
                        }
                    }
                    if (!empty($contact) && in_array('jobTitle', $show_fields, true)) {
                        $jobtitleformat = $this->config->get('jobtitle_format') ?: '#functionlabel#';
                        $jobtitle = trim((string) $contact->getJobTitle($lang, $jobtitleformat));
                        if ($jobtitle !== '') {
                            echo '<p class="jobtitle" itemprop="jobTitle">' . esc_html($jobtitle) . '</p>';
                        }
                    }
                    ?>
                 </header>
                 <?php if ($imageAfterHeader) {
                     echo $imageSection;
                 } ?>
                 <div class="profile-details">   
                    <?php
                    $address = '';

                    if (!empty($workplaces) && !empty($contact) && in_array('address', $show_fields, true)) {      
                        $wval = '';
                        $room = in_array('room', $show_fields, true);
                        $floor = in_array('floor', $show_fields, true);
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
                        $address .= $wval;

                        if (!empty($address)) {
                            echo '<div class="profile-address">';
                            echo '<h2 class="address-title">'.__('Address', 'rrze-faudir').'</h2>';
                            echo $address;
                            echo '</div>';
                        }
                    }



                    $contactlist = '';
                    if (in_array('email', $show_fields, true)) {
                        $mailadresses= $person->getEMail();
                        $wval = '';
                        foreach ($mailadresses as $mail) {
                            if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                                $formattedValue = '<a itemprop="email" href="mailto:' . esc_attr($mail) . '">' . esc_html($mail) . '</a>';
                                $wval .= '<span class="value"><span class="screen-reader-text">'.__('Email','rrze-faudir').': </span>'.$formattedValue.'</span>';
                            }                 
                        }
                        if (!empty($wval)) {
                            $contactlist .=  '<li class="email listcontent">'.$wval.'</li>';
                        }
                    }

                    if (in_array('phone', $show_fields, true)) {
                        $wval = '';    
                        $phonenumbers = $person->getPhone();     
                        foreach ($phonenumbers as $phone) {
                            $formattedPhone = FaudirUtils::format_phone_number($phone);
                            $cleanTel = preg_replace('/[^\+\d]/', '', $phone);
                            $formattedValue = '<a itemprop="telephone" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                            $wval .= '<span class="value"><span class="screen-reader-text">'.__('Phone','rrze-faudir').': </span>'.$formattedValue.'</span>';

                        }
                        if (!empty($wval)) {
                            $contactlist .= '<li class="phone listcontent">'.$wval.'</li>';
                        }
                    }
                    if (!empty($workplaces) && in_array('fax', $show_fields, true)) {
                            $wval = '';
                            foreach ($workplaces as $w => $wdata) {
                                if (!empty($wdata['fax'])) {
                                    $formattedPhone = FaudirUtils::format_phone_number($wdata['fax']);
                                    $cleanTel = preg_replace('/[^\+\d]/', '', $wdata['fax']);

                                    $formattedValue = '<a itemprop="faxNumber" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                                    $wval .= '<span class="value"><span class="screen-reader-text">'.__('Fax','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                }
                            }
                            if (!empty($wval)) {
                                 $contactlist .= '<li class="fax listcontent">'.$wval.'</li>';
                            } 

                    }
                    if (!empty($workplaces) && in_array('url', $show_fields, true)) {
                            $wval = '';
                            foreach ($workplaces as $w => $wdata) {
                                if (!empty($wdata['url'])) {
                                    $displayValue = preg_replace('/^https?:\/\//i', '', $wdata['url']);     
                                    $formattedValue = '<a href="' . esc_url($wdata['url']) . '" itemprop="url">' . esc_html($displayValue) . '</a>';
                                    $wval .= '<span class="value"><span class="screen-reader-text">'.__('URL','rrze-faudir').': </span>'.$formattedValue.'</span>';
                                }
                            }
                            if (!empty($wval)) {
                                $contactlist .= '<li class="url listcontent">'.$wval.'</li>';
                            }

                    }



                    if (!empty($contactlist)) {                       
                        echo '<div class="profile-contact">';
                        echo '<h2 class="contact-title">'.__('Contact', 'rrze-faudir').'</h2>';
                        echo '<ul class="icon list-icons">';
                        echo $contactlist;
                        echo '</ul>';
                        echo '</div>';
                    }

                    if (!empty($contact) && in_array('socialmedia', $show_fields, true)) {
                  //      $some = $contact->getSocialMedia();
                        $some = $contact->getSocialMedia(
                                    context: $person->getDisplayNameText('false')
                                );
                        if (!empty($some)) {
                            echo '<div class="profile-socialmedia">';
                            echo '<h2 class="screen-reader-text">'.__('Social Media and Websites', 'rrze-faudir').'</h2>';
                            echo $some;
                            echo '</div>';
                        }
                    }
                    if ((in_array('officehours', $show_fields, true) || in_array('consultationhours', $show_fields, true)) && !empty($workplaces) && !empty($contact)) {
                        if (count($workplaces) > 1) {
                            $showaddress = true;
                            $roompos = true;
                        } else {
                            $showaddress = false;
                            $roompos = false;
                        }

                        $hours = $cons =  '';
                        if (in_array('consultationhours', $show_fields) ) {
                            foreach ($workplaces as $w => $wdata) {
                                if (!empty($wdata['consultationHours'])) {
                                    $hours .= $contact->getConsultationsHours($wdata, 'consultationHours', $showaddress, $lang,$roompos );
                                }                                  
                                $hours .= $contact->getConsultationbyAggreement($wdata);

                            }

                            if (!empty($hours)) {
                                    $cons .=  '<h2 class="consultation-title">'.__('Consultation Hours', 'rrze-faudir').'</h2>';
                                    $cons .= $hours;
                            }
                        }
                        $hours = '';
                        if (in_array('officehours', $show_fields)) {
                            foreach ($workplaces as $w => $wdata) {
                                if (!empty($wdata['officeHours'])) { 
                                    $hours .= $contact->getConsultationsHours($wdata, 'officeHours', $showaddress, $lang, $roompos);
                                }
                            } 
                            if (!empty($hours)) {
                                    $cons .=  '<h2 class="consultation-title">'. __('Office Hours', 'rrze-faudir').'</h2>';
                                    $cons .= $hours;
                            }
                        }

                       if (!empty($cons)) {   
                           echo '<div class="profile-consultation">';
                           echo $cons;
                           echo '</div>';
                       }
                    }

                    ?>
                </div>
                <div class="profile-content-region">
                <?php

                $profilcontent = '';
                if (in_array('teasertext', $show_fields, true)) {

                        $wval = $person->getTeasertext();
                        if (!empty($wval)) {
                            $profilcontent .= '<div class="teasertext">';
                            $profilcontent .= wp_kses_post($wval);
                            $profilcontent .= '</div>';
                        }
                }

                if (in_array('content', $show_fields, true)) {                    
                        $wval = $person->getContent();
                        if (!empty($wval)) {
                            $profilcontent .= '<div class="content">';
                            $profilcontent .= $wval;
                            $profilcontent .= '</div>';
                        }
                }

                if (!empty($profilcontent)) {
                    echo '<div class="profile-content">';             
                    echo $profilcontent;
                    echo '</div>';
                }
                ?>
                </div>
            </section>    
        <?php 
    } ?>
    </div>
<?php } else { ?>
    <div class="faudir-error"><?php echo esc_html__('No contact entry could be found.', 'rrze-faudir'); ?></div>
<?php } ?>

</div>