# wahlsystem

[![Lint Code Base](https://github.com/AV-Frisia/wahlsystem/actions/workflows/linter.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/linter.yml) [![Docker Image CI](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml/badge.svg)](https://github.com/AV-Frisia/wahlsystem/actions/workflows/docker-image.yml)

Anonymes, datenbankloses Stimmabgabesystem

## Installation

### Local Setup (Development)

1. Install dependencies:
   ```bash
   composer install --no-dev
   ```

2. Run static analysis:
   ```bash
   composer run-script psalm
   ```

3. Run the app locally (e.g. PHP built-in server):
   ```bash
   php -S localhost:8080
   ```

### Docker Build & Run

1. Build the Docker image:
   ```bash
   docker build -t wahlsystem .
   ```

2. Run the container:
   ```bash
   docker run -p 8080:80 wahlsystem
   ```

3. Access the application at `http://localhost:8080`.

### Security & HTTPS

- HTTPS is required for secure vote transmission. In production, use a reverse proxy (e.g., Nginx) or configure Apache to enforce HTTPS.
- The Docker container runs on port 80 (HTTP). For HTTPS, configure your reverse proxy or use `docker-compose` with a TLS-terminating proxy.

## Usage

- **Create a vote**: POST to `/create-vote.php` with `type`, `description`, and `pin`.
- **Vote**: GET `/vote.php?pin=<pin>` to view, POST to `/vote.php?pin=<pin>` with `votedata` and `csrf_token` to submit.
- **Results**: GET `/results.php?pin=<pin>` to view results.

## Security Notes

- All vote files are stored in a private subdirectory of `sys_get_temp_dir()` (e.g. `/tmp/.wahlsystem/<pin>.json`) with `0600` permissions.
- HTTPS is mandatory for production use.
- CSRF protection is implemented on all POST endpoints.
- Session cookies are hardened with `secure`, `httponly`, and `samesite=Lax` flags.
- Path traversal is prevented by validating PINs as numeric strings only.

## CI/CD

- **Linting**: Super-linter runs on every push/PR.
- **PHP**: Linting and dependency validation via Composer.
- **Docker**: Image build and test via GitHub Actions.
- **Dependabot**: Automated dependency updates.

## Testing

Tests are not yet implemented; a `composer run-script test` placeholder is configured.