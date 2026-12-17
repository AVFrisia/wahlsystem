# wahlsystem

[![PHP Composer](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/php.yml) [![Docker Image CI](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml)

Anonymes, datenbankloses Stimmabgabesystem

## Installation

Erfordert PHP 8.1 oder neuer. Für ein Paket genügen alle Dateien im Wurzelordner; `vendor/` wird mit `composer install --no-dev` erzeugt.

Alternativ als Container:

```sh
podman build -t wahlsystem .
podman run -d -p 8080:80 -v wahl-daten:/var/lib/wahlsystem wahlsystem
```

## Konfiguration

Alle Einstellungen kommen aus Umgebungsvariablen:

| Variable | Standard | Bedeutung |
|----------|----------|-----------|
| `WAHL_STORAGE_DIR` | `<tmp>/wahlsystem` | Ablage der Wahlen (`<pin>.json`) |
| `WAHL_TWIG_CACHE` | `<projekt>/.cache/twig` | Kompilierte Twig-Templates |
| `WAHL_APP_ENV` | `prod` | `dev` aktiviert Twig-Debug |
| `WAHL_SECURE_COOKIES` | `1` | `0` nur bei Testbetrieb über HTTP |
| `WAHL_RETENTION_DAYS` | `7` | Frist, nach der ein PIN wiedervergeben wird |
| `WAHL_HASH_KEY` | automatisch erzeugt | Schlüssel zur Pseudonymisierung von IP und Session-ID |

Das Speicherverzeichnis und der Twig-Cache müssen für den Webserver beschreibbar sein. Wird `WAHL_HASH_KEY` nicht gesetzt, erzeugt die Anwendung einmalig eine zufällige Schlüsseldatei `.hash-key` im Speicherverzeichnis. Diese sollte gesichert, aber nie ins Repository gelangen.

## Recyceln alter Wahlgänge

Ein PIN bleibt `WAHL_RETENTION_DAYS` Tage nach der letzten Nutzung reserviert. Innerhalb der Frist wird kein PIN doppelt vergeben; nach Ablauf kann ein neuer Wahlgang einen alten PIN übernehmen und überschreibt dessen Datei.

## Deployment

Beim Push auf `main` läuft die CI; ist sie grün, überträgt `.github/workflows/deploy.yml` die Anwendung per `rsync` auf den Webserver und prüft sie mit einem kompletten Wahlgang (`tests/deploy-smoke.sh`). Benötigt werden die GitHub-Secrets `DEPLOY_SSH_KEY`, `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`, `DEPLOY_PATH` und `DEPLOY_URL`. Auf dem Server genügen PHP 8.1+ und HTTPS.

## Entwicklung

```sh
composer install
composer check
./tests/e2e.sh
WAHL_SECURE_COOKIES=0 php -S localhost:8000 -t . tests/e2e-router.php
```

## Format

Wahldateien haben das Format `<pin>.json`:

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
        }
    ]
}
```

`ip` und `session-id` enthalten pseudonymisierte Werte. `contents` ist je nach `type` eine Zahl (Note), `true`/`false`/`null` (Dafür/Dagegen/Enthaltung) oder ein Text (bis 500 Zeichen). Bestehende Wahldateien funktionieren weiterhin.