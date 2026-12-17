[![Aktuelle Version](https://img.shields.io/github/package-json/v/rrze-webteam/rrze-faudir/main?label=Version)](https://github.com/RRZE-Webteam/rrze-faudir)
[![Release Version](https://img.shields.io/github/v/release/rrze-webteam/rrze-faudir?label=Release+Version)](https://github.com/rrze-webteam/rrze-faudir/releases/)
[![GitHub License](https://img.shields.io/github/license/rrze-webteam/rrze-faudir)](https://github.com/RRZE-Webteam/rrze-faudir)
[![GitHub issues](https://img.shields.io/github/issues/RRZE-Webteam/rrze-faudir)](https://github.com/RRZE-Webteam/rrze-faudir/issues)

# RRZE FAUdir

Plugin zur Darstellung des Personen- und Einrichtungsverzeichnis der FAU in Websites


## Contributors

* RRZE-Webteam, http://www.rrze.fau.de (Version 2.2 and later)
* Mondula, https://mondula.com/ (Version 1 - Version 2.1)

## Copyright

GNU General Public License (GPL) Version 3

Die Funktionssymbole stammen aus [Google Material Symbols Outlined](https://github.com/google/material-design-icons/tree/10ecc14790612ca8fd164e3f4ffe9c16fc50d5b7/symbols/web) und stehen unter der [Apache-Lizenz 2.0](assets/LICENSE-material-symbols.txt). FAUdir bettet die SVG-Pfade als skalierbare Masken direkt ins CSS ein. Die FAU- und Plattformlogos bleiben eigenständige Grafiken.

## Documentation

See documenation at https://www.wp.rrze.fau.de

## Darstellungsformate in RRZE 2019 und neutralen Themes

Die verfügbare Breite des FAUdir-Blocks bestimmt das Layout. Das gilt auch für Blöcke in mehrspaltigen Seiten.

- Die Tabelle gruppiert die ausgewählten Felder unter **Person** und **Kontakt**. Unter 560 Pixeln stehen die Kontaktdaten unter den Angaben zur Person. Eine vollständig leere Spalte entfällt.
- Für **Visitenkarten** stehen im Block das Raster und die horizontale Darstellung zur Wahl. Das Raster beginnt wahlweise links oder zentriert. Die Profilbilder bleiben rund.
- Unter 480 Pixeln stehen Bild und Text bei horizontalen Visitenkarten, Kompaktansichten und Profilseiten untereinander.
- Visitenkarten und Kompaktansichten erhalten einen dezenten Rahmen. Listen, Profilseiten und die Standardansicht einer Organisation bleiben offen.

Bei eigenem Tabellen-CSS stehen die Feldklassen jetzt innerhalb der gruppierten Zellen. Zum Beispiel erreicht `.faudir-contact .faudir-email` die E-Mail-Adressen. Die älteren FAU-Themes verwenden weiterhin einzelne Tabellenzellen pro Feld.

## Profilfotos in FAU-Elemental

Unter **Einstellungen → RRZE FAUdir → Erweitert → Darstellung des Profilfotos** können Administratoren pro Website die Anzeige im Originalseitenverhältnis aktivieren. Die Option ist standardmäßig ausgeschaltet und gilt nur für Einzelprofile mit sichtbarem Foto.

Bei ausgeschalteter Option erscheint das Foto in jeder Profilbreite quadratisch. Unter 392 Pixeln steht es mittig über dem Namen.

Bei eingeschalteter Option bleibt das Foto unbeschnitten. Die Anordnung richtet sich nach der verfügbaren Breite des Profils.

- Unter 480 Pixeln steht das Foto linksbündig unter Name, Einrichtung und Stellenbezeichnung. Danach folgen Kontaktdaten und Text.
- Von 480 bis unter 768 Pixeln nutzt der Profilkopf die volle Breite. Darunter steht das Foto rechts neben Kontaktdaten und Text.
- Ab 768 Pixeln steht das Foto rechts neben dem Profilkopf. Der Text fließt um das Foto.

Eingebettete Profile behalten ihre bisherige Darstellung.

## Einzelprofile und The SEO Framework

FAUdir zeichnet öffentliche Einzelprofile als `ProfilePage` mit einer `Person` aus. Die Bildangaben der Person und der Profilseite verweisen auf das sichtbare Beitragsbild. Suchmaschinen entscheiden selbst, ob sie dieses Bild anzeigen.

Mit The SEO Framework (getestet mit der kostenlosen Version 5.2.3) hat die dort für das Profil eingetragene Canonical-URL Vorrang. Sonst verwendet FAUdir die eigene Canonical-URL und lässt bei leerem Feld die automatisch erzeugte Adresse stehen. Das gilt für den Canonical-Link, `og:url` und die Seitenadresse im `WebPage`-Eintrag. The SEO Framework steuert weiterhin die Indexierung und entscheidet, welche Tags ausgegeben werden.

Für Karten, Listen und den Filter `rrze_faudir_get_target_url` gilt diese Reihenfolge nur bei aktivierter Option `redirect_to_canonicals`. Andernfalls verlinken sie zum lokalen WordPress-Profil, sofern vorhanden.

Ein in The SEO Framework ausgewähltes Social-Bild bleibt für die Linkvorschau erhalten. Bei der automatischen Auswahl berücksichtigt das Plugin das sichtbare Profilbild und anschließend seine üblichen Ersatzbilder. Ist der FAUdir-Datensatz nicht verfügbar, entfallen Beitragsbild und Inhalt als automatische Bildquellen.

## Feedback

* https://github.com/RRZE-Webteam/rrze-faudir/issues
* webmaster@rrze.fau.de


## Filter for external plugins and themes

To get data from the plugin to use in other plugins or themes, the following filters are avaible.

* rrze_faudir_get_target_url , input: FAUdir identifier, output: URL
  
   Example usage:
    
   ```php
   $url = apply_filters('rrze_faudir_get_target_url', '', $identifier);
   ```

    To add own overwrites:

    ```php
    add_filter('rrze_faudir_get_target_url', function($url, $identifier){
	// z.B. eigene Routing-Logik, Sonderfälle, Tracking-Parameter …
	return $url;
    }, 20, 2);
    ```

    Its also possible to make a direct function call in the following ways:
    ```php
    $url = \RRZE\FAUdir\Filters::get_target_url($identifier);

    // or, if wrapper is avaible:
    $url = function_exists('faudir_get_target_url') ? faudir_get_target_url($identifier) : '';
    ```

* rrze_faudir_get_person_array , input: FAUdir identifier, output: Array with person data

    Example usage:

   ```php
   $person = apply_filters('rrze_faudir_get_person_array', [], $identifier);
   ```

   To add own overwrites:

    ```php
    add_filter('rrze_faudir_get_person_array', function(array $data, string $identifier) {
	return $data;
    }, 20, 2);
    ```

   Its also possible to make a direct function call in the following ways:

   ```php
    $person = \RRZE\FAUdir\Filters::get_person_array($identifier);

    // or, if wrapper is avaible:
    $person = function_exists('faudir_get_person_array') ? faudir_get_person_array($identifier) : [];
    ```

* Abhängig vom Theme werden die Filter 
        
    * `fau_elemental_copyright_info` (beim Theme FAU Elemental )
    * `fau_copyright_info` (bei allen anderen FAU-Themes)
  
  gesetzt. Diese enthalten bei der Ausgabe von Personenbildern mit Copyright-Text den jeweiligen text und die Bild-ID
