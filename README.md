# wahlsystem

[![PHP Composer](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml) [![Docker Image CI](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml)

Anonymes, datenbankloses Stimmabgabesystem

## Installation

Erfordert einen Server mit PHP 8.1 oder neuer (empfohlen: die jeweils aktuelle PHP-Version). Für ein Paket genügt es, alle Dateien in den Wurzelordner zu legen; `vendor/` wird dabei wie üblich mit `composer install --no-dev` erzeugt.

Alternativ gibt es ein Container-Image:

```sh
podman build -t wahlsystem .
podman run -d -p 8080:80 -v wahl-daten:/var/lib/wahlsystem wahlsystem
```

## Konfiguration

Alle Einstellungen kommen aus Umgebungsvariablen:

| Variable              | Standard                   | Bedeutung                                              |
|-----------------------|----------------------------|--------------------------------------------------------|
| `WAHL_STORAGE_DIR`    | `<tmp>/wahlsystem`         | Ablage der Wahlen (`<pin>.json`)                       |
| `WAHL_TWIG_CACHE`     | `<projekt>/.cache/twig`    | Kompilierte Twig-Templates                             |
| `WAHL_APP_ENV`        | `prod`                     | `dev` aktiviert Twig-Debug und `strict_variables`      |
| `WAHL_SECURE_COOKIES` | `1`                        | `0` nur bei Testbetrieb über unverschlüsseltes HTTP    |
| `WAHL_RETENTION_DAYS` | `7`                        | Aufbewahrungsfrist für Wahlen (siehe Löschung)         |
| `WAHL_HASH_KEY`       | automatisch erzeugt        | Schlüssel zur Pseudonymisierung von IP und Session-ID (mindestens 32 Zeichen) |

Verzeichnis für `WAHL_STORAGE_DIR` und `WAHL_TWIG_CACHE` müssen für den Webserver beschreibbar sein.

Wird `WAHL_HASH_KEY` nicht gesetzt, erzeugt die Anwendung einmalig eine zufällige Schlüsseldatei `<WAHL_STORAGE_DIR>/.hash-key` (Modus `0600`). Diese Datei sollte gesichert werden, aber nie ins Repository gelangen; wird sie gelöscht, ändern sich alle Hashes, und bereits abgegebene Stimmen lassen sich keiner Session mehr zuordnen.

## Löschung alter Wahlen

Die Wahlseite sagt zu, dass Stimmen sieben Tage anonym gespeichert und danach gelöscht werden. Das erledigt `bin/purge.php`, das einmal täglich per Cron laufen sollte:

```cron
0 4 * * *  php /var/www/html/bin/purge.php
```

`php bin/purge.php --dry-run` listet die zu löschenden Wahlgänge, ohne sie zu löschen. Eine Wahl wird gelöscht, sobald ihre Datei (also die zuletzt abgegebene Stimme) älter als `WAHL_RETENTION_DAYS` ist.

## Deployment

Beim Push auf `main` läuft zunächst die CI (`.github/workflows/php.yml`); ist sie grün, überträgt `.github/workflows/deploy.yml` die Anwendung per `rsync` über SSH auf den Webserver und prüft sie anschließend mit einem kompletten Wahlgang (`tests/deploy-smoke.sh`: Anlegen, Abstimmen, Ergebnis). Die Wahldatei des Testdurchlaufs wird danach über SSH wieder gelöscht.

Benötigt werden das GitHub-Secret `DEPLOY_SSH_KEY` (privater Schlüssel eines eigenen Deploy-Zugangs) sowie `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`, `DEPLOY_PATH` und `DEPLOY_URL` in der Workflow-Datei. Auf dem Server selbst ist nichts vorzubereiten: PHP 8.1 oder neuer und HTTPS genügen. Bestehende `.htaccess`-Dateien und `.well-known/acme-challenge/` bleiben vom Deployment unangetastet.

Stimmen landen im systemweiten Temp-Verzeichnis (`<tmp>/wahlsystem`), also außerhalb des synchronisierten Verzeichnisses – Deployments löschen sie nicht. Leert der Hoster das Temp-Verzeichnis jedoch, gehen laufende Wahlgänge verloren und `.hash-key` wird neu erzeugt; doppelte Stimmabgaben wären danach nicht mehr erkennbar. In dem Fall dauerhaft `WAHL_STORAGE_DIR` setzen (z. B. per `SetEnv` in der Apache-Konfiguration) und für die Löschung alter Wahlgänge den oben beschriebenen Cron einrichten.

## Entwicklung

```sh
composer install          # inkl. Entwicklungsabhängigkeiten (PHPUnit, Psalm)
composer check            # statische Analyse + Unit-Tests
./tests/e2e.sh            # End-to-End-Test gegen den eingebauten PHP-Server
WAHL_SECURE_COOKIES=0 php -S localhost:8000 -t . tests/e2e-router.php   # lokal ausprobieren
```

## Sicherheit

### HTTPS

Es ist imperativ, dass HTTPS benutzt wird, damit Wahldaten sowie PINs nur zwischen Wähler und Server sichtbar sind. Session-Cookies werden mit `HttpOnly`, `SameSite=Lax` und – sobald `WAHL_SECURE_COOKIES=1` (Standard) gesetzt ist – mit `Secure` gesetzt; `Strict-Transport-Security` wird gesendet, sobald die Anfrage über HTTPS kommt oder `WAHL_SECURE_COOKIES=1` gesetzt ist (nützlich vor einem TLS-terminierenden Proxy). Alle Seiten senden `Cache-Control: no-store`, damit Wahldaten in keinem Zwischenspeicher landen.

### Härtung

PINs werden auf genau vier Ziffern geprüft, Formulare sind mit einem CSRF-Token geschützt, Ballots werden typabhängig validiert (Note 1–5, Ja/Nein/Enthaltung, Text bis 500 Zeichen) und Lese-/Schreibzugriffe erfolgen unter `flock()` mit atomarem `rename()`.

### Speicherung der Wahldateien

Wahldateien werden im konfigurierten Speicherverzeichnis gespeichert. Unter Unixoiden Systemen wird die Datei auch mit `0600`-Berechtigungen versehen um vor Zugriff Anderer zu schützen. Neben den Wahldateien liegen dort zwei Punktdateien: `.hash-key` (der Pseudonymisierungsschlüssel) und `.lock` (die Schreibsperre). Beide werden vom Aufräumen nicht berührt und dürfen nicht gelöscht werden; ohne `.hash-key` lassen sich bereits abgegebene Stimmen keiner Session mehr zuordnen.

### Anonymisierung personenbezogener Daten

In die Wahldateien gelangen keine personenbezogenen Daten im Klartext:

- Die **IP-Adresse** wird nicht gespeichert.
- Die **Session-ID**, die eine Wählerin über mehrere Stimmabgaben hinweg identifizieren könnte, wird nicht gespeichert.

Beide Werte werden vor dem Schreiben mit einem server-seitigen Schlüssel pseudonymisiert (HMAC-SHA256, auf 128 Bit gekürzt). Ein einfacher `sha1()` reicht dafür nicht aus, da sich IPv4-Adressen in Sekunden zurückrechnen lassen. Ohne den Schlüssel (`WAHL_HASH_KEY` bzw. `.hash-key`) sind die gespeicherten Werte nicht mehr zuzuordnen.

## Format

```json
{
    "pin": "0520",
    "description": "Entlastung des Fuxmajors",
    "type": "grade",
    "votes": [
        {
            "time": 1618270119,
            "ip": "6457baf47c287571ef107d7a338a0b53",
            "session-id": "26b1521e5d6aad6c272802b5389f88c4",
            "contents": 2
        },
        {
            "time": 1618270123,
            "ip": "8d1c9f0ea2b34c75d6e0f1a2b3c4d5e6",
            "session-id": "b4f0d2c8a1e34f67b90c1d2e3f4a5b6c",
            "contents": 1
        }
    ]
}
```

*Beispiel: 2 eingegangene Stimmen zur Entlastung des Fuxmajors*

`ip` und `session-id` enthalten pseudonymisierte Werte (siehe oben), keine Klardaten.

Das Format bleibt gegenüber früheren Versionen lesbar, bestehende Wahldateien funktionieren weiter. `contents` ist je nach `type` eine Zahl (Note), `true`/`false`/`null` (Dafür/Dagegen/Enthaltung) oder ein Text.

### Hinweis zu älteren Wahldateien

Wahldateien aus Versionen vor dieser Umstellung enthalten in `session-id` die **Klartext-Session-ID** (und in `ip` einen ungesalzenen SHA-1 der Adresse, der sich zurückrechnen lässt). Diese Dateien werden nicht automatisch migriert, da sich die Klartext-Session-ID nicht rekonstruieren lässt. Sie unterliegen aber derselben Aufbewahrungsfrist und werden von `bin/purge.php` nach spätestens `WAHL_RETENTION_DAYS` gelöscht; bis dahin sollte das Speicherverzeichnis entsprechend geschützt sein.
