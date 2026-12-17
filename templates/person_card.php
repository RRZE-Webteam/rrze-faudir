<?php
use RRZE\FAUdir\FaudirUtils;
use RRZE\FAUdir\Person;

if (!defined('ABSPATH')) {
    exit;
}

if (empty($persons) && !$this->config->get('show_error_message')) {
    return;
}
?>
<div class="faudir">
<?php
$lang = FaudirUtils::getLang();
$isElemental = FaudirUtils::isFauElemental();
$normalize_titles = $this->config->get('default_normalize_honorificPrefix');

if (!empty($persons)) {
    ?>
    <div class="format-card">
        <?php
        foreach ($persons as $persondata) {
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

            $aria_id = $this->getSectionTitleId($displayname);
            $profileUrl = esc_url($final_url);
            $linkName = $profileUrl !== '' && $aria_id !== '' && in_array('link', $show_fields, true);
            $image = in_array('image', $show_fields, true) ? $person->getImage() : '';
            // The image can link to the profile even when the name is plain text.
            $linkImage = $image !== '' && $profileUrl !== '' && filter_var($final_url, FILTER_VALIDATE_URL);
            $combinedLink = $linkImage && $linkName;

            if ($linkImage && !$combinedLink) {
                $name = $aria_id !== '' ? trim(wp_strip_all_tags($displayname)) : $person->getDisplayNameText((bool) $normalize_titles);
                $label = $name !== ''
                    /* Translators: %s is the name of the person shown in the profile image. */
                    ? sprintf(__('Profile of %s', 'rrze-faudir'), $name)
                    : __('View profile', 'rrze-faudir');
                $image = '<a href="' . $profileUrl . '" aria-label="' . esc_attr($label) . '">' . $image . '</a>';
            }
            $imageSection = $image !== '' ? '<div class="profile-image-section">' . $image . '</div>' : '';
            ?>
            <section class="format-card-container"<?php if ($aria_id !== '') { ?> aria-labelledby="<?php echo esc_attr($aria_id); ?>"<?php } ?> itemscope itemtype="https://schema.org/Person">
                <?php if (!$combinedLink) {
                    echo $imageSection;
                } ?>
                <header class="profile-header">
                    <?php
                    if ($aria_id !== '') {
                        // Only the visible name labels the link, even when the photo has a credit.
                        if ($combinedLink) {
                            echo '<a class="profile-identity" itemprop="url" href="' . $profileUrl . '" aria-labelledby="' . esc_attr($aria_id) . '">';
                            echo $imageSection;
                        }
                        $value = $linkName && !$combinedLink
                            ? '<a itemprop="url" href="' . $profileUrl . '">' . $displayname . '</a>'
                            : $displayname;
                        echo '<h1 id="' . esc_attr($aria_id) . '">' . $value . '</h1>';
                        if ($combinedLink) {
                            echo '</a>';
                        }
                    }

                    $organizationHtml = '';
                    if (!empty($contact) && in_array('organization', $show_fields, true)) {
                        $organizationHtml = '<p class="organisation_name">' . $contact->getOrganizationName($lang) . '</p>';
                    }

                    $jobTitleHtml = '';
                    if (!empty($contact) && in_array('jobTitle', $show_fields, true)) {
                        $jobtitleformat = '#functionlabel#';
                        if (!empty($this->config->get('jobtitle_format'))) {
                            $jobtitleformat = $this->config->get('jobtitle_format');
                        }
                        $jobTitleHtml = '<p class="jobtitle">' . esc_html($contact->getJobTitle($lang, $jobtitleformat)) . '</p>';
                    }
                    // Keep the spoken order in sync with each theme's visual order.
                    echo $isElemental ? $jobTitleHtml . $organizationHtml : $organizationHtml . $jobTitleHtml;
                    ?>
                </header>

                <div class="profile-details">
                    <?php
                    $contactlist = '';

                    if (in_array('email', $show_fields, true)) {
                        $mailadresses = $person->getEMail();
                        $items = [];
                        foreach ($mailadresses as $mail) {
                            if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                                $formattedValue = '<a itemprop="email" href="mailto:' . esc_attr($mail) . '">' . esc_html($mail) . '</a>';
                                $items[] = '<span class="value"><span class="screen-reader-text">' . esc_html__('Email', 'rrze-faudir') . ': </span>' . $formattedValue . '</span>';
                            }
                        }
                        if (!empty($items)) {
                            $contactlist .= '<li class="email listcontent">' . implode('<br>', $items) . '</li>';
                        }
                    }

                    if (in_array('phone', $show_fields, true)) {
                        $items = [];
                        $phonenumbers = $person->getPhone();
                        foreach ($phonenumbers as $phone) {
                            $formattedPhone = FaudirUtils::format_phone_number($phone);
                            $cleanTel = preg_replace('/[^\+\d]/', '', $phone);
                            $formattedValue = '<a itemprop="telephone" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                            $items[] = '<span class="value"><span class="screen-reader-text">' . esc_html__('Phone', 'rrze-faudir') . ': </span>' . $formattedValue . '</span>';
                        }
                        if (!empty($items)) {
                            $contactlist .= '<li class="phone listcontent">' . implode('<br>', $items) . '</li>';
                        }
                    }

                    if (in_array('fax', $show_fields, true) && !empty($workplaces)) {
                        $items = [];
                        foreach ($workplaces as $wdata) {
                            if (!empty($wdata['fax'])) {
                                $formattedPhone = FaudirUtils::format_phone_number($wdata['fax']);
                                $cleanTel = preg_replace('/[^\+\d]/', '', $wdata['fax']);
                                $formattedValue = '<a itemprop="faxNumber" href="tel:' . esc_attr($cleanTel) . '">' . esc_html($formattedPhone) . '</a>';
                                $items[] = '<span class="value"><span class="screen-reader-text">' . esc_html__('Fax', 'rrze-faudir') . ': </span>' . $formattedValue . '</span>';
                            }
                        }
                        if (!empty($items)) {
                            $contactlist .= '<li class="fax listcontent">' . implode('<br>', $items) . '</li>';
                        }
                    }

                    if (in_array('url', $show_fields, true) && !empty($workplaces)) {
                        $items = [];
                        foreach ($workplaces as $wdata) {
                            if (!empty($wdata['url'])) {
                                $displayValue = preg_replace('/^https?:\/\//i', '', $wdata['url']);
                                $formattedValue = '<a href="' . esc_url($wdata['url']) . '" itemprop="url">' . esc_html($displayValue) . '</a>';
                                $items[] = '<span class="value"><span class="screen-reader-text">' . esc_html__('URL', 'rrze-faudir') . ': </span>' . $formattedValue . '</span>';
                            }
                        }
                        if (!empty($items)) {
                            $contactlist .= '<li class="url listcontent">' . implode('<br>', $items) . '</li>';
                        }
                    }
                    $iconsHtml = '';
                    if (!empty($contactlist)) {
                        $iconsHtml = '<div class="profile-contact icon icon-list">'
                            . '<h2 class="screen-reader-text">' . esc_html__('Contact', 'rrze-faudir') . '</h2>'
                            . '<ul class="list-icons">' . $contactlist . '</ul></div>';
                    }

                    if (!empty($contact) && in_array('socialmedia', $show_fields, true)) {
                        $some = $contact->getSocialMedia('span', context: $person->getDisplayNameText('false'));
                        if (!empty($some)) {
                            $iconsHtml .= '<div class="profile-socialmedia">'
                                . '<h2 class="screen-reader-text">' . esc_html__('Social Media and Websites', 'rrze-faudir') . '</h2>'
                                . $some . '</div>';
                        }
                    }

                    $teaserHtml = '';
                    if (in_array('teasertext', $show_fields, true)) {
                        $teaser = $person->getTeasertext();
                        if (!empty($teaser)) {
                            $teaserHtml = '<div class="teasertext">' . wp_kses_post($teaser) . '</div>';
                        }
                    }
                    echo $isElemental ? $teaserHtml . $iconsHtml : $iconsHtml . $teaserHtml;
                    ?>
                    
                </div>
            </section>
            <?php
        }
        ?>
    </div>
    <?php
} else {
    ?>
    <div class="faudir-error"><?php echo esc_html__('No contact entry could be found.', 'rrze-faudir'); ?></div>
    <?php
}
?>
</div>