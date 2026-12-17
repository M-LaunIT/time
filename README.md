# LAUN IT Zeit

Eine kleine Zeiterfassung zum Selbsthosten mit PHP und SQLite. Für Browser am Desktop und Smartphone, mit persönlichem Login. Veröffentlicht unter der [MIT-Lizenz](LICENSE).

## Funktionen

- Kunden und deren Projekte oder Themen anlegen, bearbeiten und archivieren.
- Kollegen und Partner als Personen verwalten und deren Zeiten über den eigenen Zugang erfassen.
- Zeiten nachtragen: Datum mit Von/Bis oder direkt eine Dauer (`1:30`, `1,5`, `1.5`).
- Mehrere Personen gleichzeitig auswählen und dieselbe Tätigkeit mit gleicher Dauer für alle erfassen.
- Gemeinsame serverseitige Stoppuhr mit Personenauswahl, Kunde, optionalem Projekt und Beschreibung. Auf einem Gerät starten, auf einem anderen stoppen.
- Zeitenliste mit Zeitraum, Kunde, Person, Textsuche, Bearbeitung, Löschung nach Bestätigung und Gesamtsumme über alle Seiten.
- Tages-, Wochen- und Monatssummen aller Personen; laufende Stoppuhren zählen nach dem Speichern dazu.
- CSV-Export der gefilterten Zeiten inklusive Person und sekundengenauer Dauer.
- Passwortänderung, die andere angemeldete Sitzungen ungültig macht.

Die Anwendung hat **einen persönlichen Login**. Kollegen und Partner sind verwaltete Personen, denen der Besitzer Zeiten zuordnet. Sie erhalten darüber keine eigenen Zugänge. „Ich“ steht für die eigenen Zeiten; vorhandene Buchungen bleiben bei einer Aktualisierung dieser Person zugeordnet.

## Gemeinsam erfassen

Beim Nachtragen und beim Starten der Stoppuhr können „Ich“ und weitere Personen gemeinsam ausgewählt werden. Für jede ausgewählte Person wird eine eigene Buchung mit derselben Dauer, Kunden-/Projektzuordnung und Beschreibung gespeichert. Die Vorschau zeigt die Dauer je Person und die Summe der Personenstunden: zwei Personen mit je einer Stunde ergeben zwei Stunden insgesamt.

Jede entstandene Buchung kann anschließend einzeln korrigiert oder gelöscht werden. Bei einer gemeinsamen Stoppuhr starten und stoppen alle ausgewählten Personen gleichzeitig; bei einer Erfassung über Mitternacht erhält jede Person ihre eigenen Tagesabschnitte. Fehlende, unbekannte oder archivierte Personen führen zur vollständigen Ablehnung der neuen Erfassung. Wiederholtes Absenden erzeugt keine weiteren Buchungen.

## Voraussetzungen

- PHP **8.2 oder neuer**, mit PDO und `pdo_sqlite`.
- Apache mit Unterstützung für die mitgelieferten `.htaccess`-Dateien.
- Eine eigene Domain oder Subdomain mit gültigem **HTTPS**-Zertifikat. Installation im Wurzelverzeichnis dieser Domain, nicht in einem URL-Unterordner.
- Ein für PHP beschreibbares **privates Verzeichnis außerhalb des DocumentRoot**.

Für die Anwendung sind weder Composer noch Node.js oder ein Buildschritt erforderlich. Es werden keine externen Schriftarten, Analysedienste oder anderen Webdienste geladen. Node.js und Playwright werden nur für Entwicklungstests benötigt.

## Installation auf einem Webspace

1. Repository klonen oder als ZIP herunterladen.
2. `web/app/config.example.php` nach `web/app/config.local.php` kopieren. Die eigene HTTPS-Adresse und den absoluten privaten Speicherpfad eintragen:

   ```php
   <?php
   return [
       'app_url' => 'https://zeit.example.org',
       'storage_dir' => '/home/benutzer/priv/laun-time',
   ];
   ```

3. Einmalige Einrichtungsunterlagen lokal erzeugen:

   ```sh
   php scripts/setup.php --url=https://zeit.example.org
   ```

   Es entstehen `.local/installation/setup.key` und `.local/installation/Zugang_einrichten.html`. Das Skript gibt nur Dateipfade aus und überschreibt keine vorhandenen Schlüssel. Alternativ kann es auf dem Server mit `--storage=/home/benutzer/priv/laun-time` direkt in das private Verzeichnis schreiben.

4. **Nur den Inhalt von `web/`** in das Webverzeichnis der Domain hochladen, einschließlich `.htaccess` und der angepassten `app/config.local.php`.
5. Den erzeugten **`setup.key` ausschließlich in das konfigurierte private Verzeichnis** hochladen. Dort legt die App später auch `time.sqlite` und die Sitzungen ab. Den Schlüssel und die lokale Einrichtungsdatei niemals in das öffentliche Webverzeichnis hochladen.
6. `.local/installation/Zugang_einrichten.html` auf dem eigenen Rechner öffnen, dem Einrichtungslink folgen und Benutzername sowie Passwort festlegen. Danach Kunden, Projekte und Personen anlegen.

Die private Konfiguration ist durch `.gitignore` ausgeschlossen. Statt der Konfigurationsdatei können `TIME_APP_URL` und `TIME_STORAGE_DIR` als Server-Umgebungsvariablen gesetzt werden; sie haben Vorrang. Die bisherige LAUN-IT-Serverstruktur bleibt als Rückfallwert kompatibel, für eine eigene Installation die Werte ausdrücklich konfigurieren.

HTTPS muss im Hoster-Panel aktiviert sein. HTTP kann vollständig deaktiviert bleiben; falls es aktiv ist, dort zusätzlich eine Weiterleitung auf die eigene HTTPS-Adresse einstellen. PHP erzwingt HTTPS für die Anwendung. Bei einem Reverse Proxy muss der Webserver den verifizierten HTTPS-Zustand korrekt an PHP übergeben; ungeprüfte Forwarded-Header übernimmt die App nicht.

Der Einrichtungslink funktioniert einmalig. Der Schlüssel wird als URL-Fragment übergeben und sofort aus der Adressleiste entfernt. Nach erfolgreicher Einrichtung wird die serverseitige Schlüsseldatei gelöscht und weitere Einrichtung abgelehnt. Die lokalen Einrichtungsunterlagen anschließend löschen oder geschützt aufbewahren. Einen Einrichtungsschlüssel nur für eine neue Installation verwenden, nicht zum Zurücksetzen eines bestehenden Zugangs.

## Aktualisierung und Datenhaltung

Die Quelldateien unter `web/` aktualisieren; die eigene `app/config.local.php` behalten. Das private Datenverzeichnis gehört nicht zu den hochgeladenen Quelldateien und wird nicht überschrieben.

Vor einer erforderlichen Datenbankumstellung erzeugt die App automatisch eine konsistente SQLite-Sicherung unter `<privates Verzeichnis>/_Old/`. Bestehende Buchungen und eine gegebenenfalls laufende Stoppuhr behalten ihre Personenzuordnung. Buchungen aus der ersten Version bleiben eigene Zeiten. Der Vorgang wird anhand der Schemaversion nur einmal ausgeführt.

Archivierte Kunden, Projekte und Personen bleiben an ihren vorhandenen Zeitbuchungen erhalten. Für neue Buchungen stehen aktive Einträge zur Verfügung. Beim Bearbeiten einer Buchung können auch deren archivierte Zuordnungen erhalten bleiben. Eine Person mit laufender Stoppuhr kann erst nach deren Stopp archiviert werden.

Den Hoster-Backupplan um das **private Datenverzeichnis** ergänzen. Ein Backup der Webdateien enthält keine Buchungen. Für SQLite-Kopien im laufenden WAL-Betrieb die SQLite-Backup-API oder `VACUUM INTO` verwenden; eine einzelne Kopie von `time.sqlite` kann noch ausstehende WAL-Änderungen verpassen. CSV ist ein zusätzlicher Zeitdatenexport und enthält keine Login-Daten oder Stammdaten ohne Buchungen.

## Zeitregeln

- Einheitliche Zeitzone **Europe/Berlin**, unabhängig von der Gerätezeitzone.
- Von/Bis zählt die tatsächlich verstrichene Zeit, einschließlich Sommer-/Winterzeit. Nicht existierende Uhrzeiten werden abgewiesen. Die wiederholte Stunde im Herbst ist ohne zusätzlichen UTC-Offset nicht eindeutig; bei Bedarf die tatsächliche Dauer direkt eingeben.
- Manuelle Von/Bis-Einträge liegen innerhalb eines Kalendertags. Über Mitternacht zwei Buchungen anlegen.
- Eine Stoppuhr wird beim Stoppen an lokalen Mitternachtsgrenzen aufgeteilt, ohne Zeitverlust und ohne Rundung auf Abrechnungseinheiten.
- Eine Stoppuhr läuft gleichzeitig. Die geöffnete Oberfläche gleicht sich alle 15 Sekunden und bei der Rückkehr zur Seite mit dem Server ab.
- Änderungen benötigen Versionsnummern und überschreiben keine neueren Bearbeitungen eines anderen Geräts.
- Beschreibung oder Person einer Stoppuhrbuchung können geändert werden, ohne deren ursprüngliche Sekunden zu verändern. Zum Korrigieren von Zeit/Datum eine manuelle Eingabeart wählen.
- Wiederholtes Absenden desselben manuellen Entwurfs erzeugt keine zweite Buchung.
- Die App benötigt eine Internetverbindung; Offline-Erfassung ist nicht enthalten.

## Entwicklung und Tests

Benötigt werden PHP mit SQLite, Python 3 und optional Node.js ab Version 20 für Playwright. Die API- und Migrationstests starten eigene lokale Server und verwenden ausschließlich isolierte Beispieldaten unter `.local/`.

```sh
php tests/domain.php
python tests/migration.py
python tests/integration.py
node --check web/assets/app.js

# Optionale Browserprüfung
npm ci
npx playwright install chromium
npm run test:browser
```

`TIME_PHP` kann auf eine andere PHP-CLI zeigen; ansonsten wird `php` aus dem PATH verwendet. Unter Windows können die Browsertests vorhandenes Chrome oder Edge verwenden. Alternativ nutzen sie den installierten Playwright-Chromium. `TIME_PLAYWRIGHT` erlaubt eine abweichende lokale Playwright-Installation. Screenshots werden unter `.local/screenshots/` abgelegt.

Für einen eigenen lokalen Entwicklungsserver `TIME_ENV=development` und `TIME_STORAGE_DIR=<Projekt>/.local/development` setzen. Mit `php -S 127.0.0.1:8080 -t web tests/router.php` starten. Diesen Entwicklungsmodus nicht für einen öffentlich erreichbaren Server verwenden. Die Einrichtungsfunktion benötigt auch lokal den über `scripts/setup.php` erzeugten Code; einen HTTPS-Einrichtungslink dort gegebenenfalls nicht verwenden, sondern den lokalen Browserdialog ausfüllen.

Nach einem eigenen Deployment lassen sich öffentliche Startseite, HTTPS, Zugriffssperren und Assets lesend prüfen:

```sh
python tests/live.py https://zeit.example.org
node tests/live-browser.mjs https://zeit.example.org
```

Die automatischen Tests decken unter anderem Anmeldung, CSRF, einmalige Einrichtung, Wertevalidierung, Zeitumstellungen, Zuordnungen, Personenfilter und Export, Archivierung, konkurrierende Änderungen, den Timer über zwei Sitzungen, Mitternachtsaufteilung, Datenbankmigration und Sicherung, Seitennavigation sowie Passwortwechsel und Anmeldebegrenzung ab. Der Browsertest prüft die Bedienung am Desktop und bei 390 Pixel Bildschirmbreite sowie JavaScript-/CSP-Fehler.

## Beiträge und Lizenz

Fehlerberichte und Verbesserungsvorschläge sind willkommen. Bitte keine persönlichen Kunden-, Zeit- oder Zugangsdaten in Issues, Screenshots oder Commits veröffentlichen. Änderungen an Buchungslogik, Anmeldung oder Datenbankmigration mit passenden Tests ergänzen.

Die Software steht unter der [MIT-Lizenz](LICENSE). Die öffentliche Veröffentlichung enthält Quellcode, Tests und Dokumentation; persönliche Datenbanken, Schlüssel, Einrichtungslinks, Zugangsdaten und lokale Archive sind ausgeschlossen.
