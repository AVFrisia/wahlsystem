# wahlsystem

[![Lint Code Base](https://github.com/AV-Frisia/wahlsystem/actions/workflows/linter.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/linter.yml) [![PHP Composer](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml) [![Docker Image CI](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml)

Anonymes, datenbankloses Stimmabgabesystem

## Installation

Erfordert einen Server mit PHP 8.1 oder neuer. Für ein Paket genügt es, alle Dateien in den Wurzelordner zu legen; `vendor/` wird dabei wie üblich mit `composer install --no-dev` erzeugt.

Alternativ gibt es ein Container-Image:

```sh
podman build -t wahlsystem .
podman run -d -p 8080:80 -v wahl-daten:/tmp/wahlsystem wahlsystem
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

Verzeichnis für `WAHL_STORAGE_DIR` und `WAHL_TWIG_CACHE` müssen für den Webserver beschreibbar sein.

## Löschung alter Wahlen

Die Wahlseite sagt zu, dass Stimmen sieben Tage anonym gespeichert und danach gelöscht werden. Das erledigt `bin/purge.php`, das einmal täglich per Cron laufen sollte:

```cron
0 4 * * *  php /var/www/html/bin/purge.php
```

`php bin/purge.php --dry-run` zeigt nur an, was gelöscht würde. Eine Wahl wird gelöscht, sobald ihre Datei (also die zuletzt abgegebene Stimme) älter als `WAHL_RETENTION_DAYS` ist.

## Entwicklung

```sh
composer install          # inkl. Entwicklungsabhängigkeiten (PHPUnit, Psalm)
composer check            # statische Analyse + Unit-Tests
./tests/e2e.sh            # End-to-End-Test gegen den eingebauten PHP-Server
php -S localhost:8000 -t . tests/e2e-router.php   # lokal ausprobieren
```

## Sicherheit

### HTTPS

Es ist imperativ, dass HTTPS benutzt wird, damit Wahldaten sowie PINs nur zwischen Wähler und Server sichtbar sind. Session-Cookies werden mit `HttpOnly` und `SameSite=Lax` gesetzt; `Strict-Transport-Security` wird gesendet, sobald die Anfrage über HTTPS kommt.

### Härtung

PINs werden auf genau vier Ziffern geprüft, Formulare sind mit einem CSRF-Token geschützt, Ballots werden typabhängig validiert (Note 1–5, Ja/Nein/Enthaltung, Text bis 500 Zeichen) und Lese-/Schreibzugriffe erfolgen unter `flock()` mit atomarem `rename()`.

### Speicherung der Wahldateien

Wahldateien werden im konfigurierten Speicherverzeichnis gespeichert. Unter Unixoiden Systemen wird die Datei auch mit `0600`-Berechtigungen versehen um vor Zugriff Anderer zu schützen. Die IP-Adresse der Wähler:innen wird nur als SHA-1-Hash abgelegt.

## Format

```json
{
    "pin": "0520",
    "description": "Entlastung des Fuxmajors",
    "type": "grade",
    "votes": [
        {
            "time": 1618270119,
            "ip": "192.168.1.128",
            "session-id": "8O3Bjrnr50fzly3Vc0ifku2wuMYnuM8w",
            "contents": 2
        },
        {
            "time": 1618270123,
            "ip": "192.168.1.69",
            "session-id": "TqCPomTL7mI0XSGyxBhLrdVKbWYgh04a",
            "contents": 1
        }
    ]
}
```

*Beispiel: 2 eingegangene Stimmen zur Entlastung des Fuxmajors*

Das Format bleibt gegenüber früheren Versionen unverändert, bestehende Wahldateien funktionieren weiter. `contents` ist je nach `type` eine Zahl (Note), ``true``/``false``/``null`` (Dafür/Dagegen/Enthaltung) oder ein Text.
