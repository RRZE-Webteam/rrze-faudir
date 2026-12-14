# FAUdir-Regressionstests

Im Pluginverzeichnis die JavaScript-Abhängigkeiten mit `npm install` installieren. Anschließend prüft `npm run test:js` die Blockmigration.

Für die PHP-Integrationstests PHP 8.3 oder höher verwenden. WordPress-PHPUnit erstellt seine Tabellen in einer separaten, leeren Datenbank namens `rrze_faudir_tests`. Dem Testbenutzer die Rechte für diese Datenbank geben und die Verbindung über `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` und `WP_TESTS_DB_HOST` konfigurieren. Ein lokaler Socket kann als `localhost:/pfad/mysql.sock` angegeben werden.

```sh
composer install --working-dir=tests
vendor/bin/phpunit -c tests/phpunit.xml.dist
```

In einer Plugin-Installation wird WordPress automatisch gefunden. Für einen separaten Checkout `WP_CORE_DIR` auf das WordPress-Verzeichnis setzen. Die Tests laufen als Multisite und verwenden simulierte FAUdir-Antworten.

## Optionaler Test mit The SEO Framework 5.2.3

Über `RRZE_FAUDIR_TSF_FILE` lässt sich die lokale Datei `autodescription.php` mit ihrem absoluten Pfad einbinden. Der Test lädt das Plugin nur in der Testinstallation. Ohne diese Variable bleibt die reguläre Testsuite unabhängig von The SEO Framework.

```sh
RRZE_FAUDIR_TSF_FILE="$PWD/../autodescription/autodescription.php" \
    vendor/bin/phpunit -c tests/phpunit.xml.dist tests/phpunit/SeoFrameworkTest.php
```

Jeder Fall läuft in einem eigenen PHP-Prozess, da The SEO Framework die Metadaten der aktuellen Seite bis zum Ende der Anfrage speichert. Geprüft werden der von `wp_head()` erzeugte HTML-Kopf und das gerenderte FAUdir-Profil mit einer synthetischen Person und echten WordPress-Testbildern.

Für eine separate Validierung kann der Test das Profil mit sichtbarem Bild und FAUdir-Canonical lokal speichern. `RRZE_FAUDIR_TSF_EXPORT` erwartet einen neuen absoluten Dateinamen mit der Endung `.html` im temporären Verzeichnis. Vorhandene Dateien bleiben erhalten. Der Test überträgt keine Daten an Validatoren.

```sh
export_dir="$(mktemp -d)"
RRZE_FAUDIR_TSF_FILE="$PWD/../autodescription/autodescription.php" \
    RRZE_FAUDIR_TSF_EXPORT="$export_dir/profil.html" \
    vendor/bin/phpunit -c tests/phpunit.xml.dist tests/phpunit/SeoFrameworkTest.php
printf '%s\n' "$export_dir/profil.html"
```
