# FAUdir-Regressionstests

Im Pluginverzeichnis die JavaScript-Abhängigkeiten mit `npm install` installieren. Anschließend prüft `npm run test:js` die Blockmigration.

Für die PHP-Integrationstests PHP 8.3 oder höher verwenden. WordPress-PHPUnit erstellt seine Tabellen in einer separaten, leeren Datenbank namens `rrze_faudir_tests`. Dem Testbenutzer die Rechte für diese Datenbank geben und die Verbindung über `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` und `WP_TESTS_DB_HOST` konfigurieren. Ein lokaler Socket kann als `localhost:/pfad/mysql.sock` angegeben werden.

```sh
composer install --working-dir=tests
vendor/bin/phpunit -c tests/phpunit.xml.dist
```

In einer Plugin-Installation wird WordPress automatisch gefunden. Für einen separaten Checkout `WP_CORE_DIR` auf das WordPress-Verzeichnis setzen. Die Tests laufen als Multisite und verwenden simulierte FAUdir-Antworten.
