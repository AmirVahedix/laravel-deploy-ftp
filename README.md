# Laravel FTP Deploy (`amirvahedix/laravel-deploy-ftp`)

[![Latest Stable Version](https://poser.pugx.org/amirvahedix/laravel-deploy-ftp/v/stable)](https://packagist.org/packages/amirvahedix/laravel-deploy-ftp)
[![License](https://poser.pugx.org/amirvahedix/laravel-deploy-ftp/license)](https://packagist.org/packages/amirvahedix/laravel-deploy-ftp)

A lightweight Laravel package to deploy files modified in Git (plus compiled assets like `public/build`) to any shared hosting or server via FTP/FTPS.

## Features

- 🚀 **Git-based deployment**: Deploy modified files based on Git commits, tags, or `git status`.
- 📁 **Asset inclusion**: Automatically includes compiled frontend assets (`public/build`).
- 🛑 **Exclusions**: Automatically excludes sensitive `.env` files, `.git/`, `vendor/`, `node_modules/`, and custom specified paths.
- ⚙️ **Config & `.env` driven**: Easily configured via `config/deploy-ftp.php` or `.env` variables.
- 🧪 **Dry-run mode**: Preview files to be uploaded before performing actual transfer.
- ✏️ **Remote File Editing**: Download and edit any file on the remote FTP host using `vim` (or a custom editor) and re-upload automatically on save.

## Installation

Install the package via Composer in any Laravel project:

```bash
composer require amirvahedix/laravel-deploy-ftp
```

*(The package uses Laravel Service Discovery and will automatically register the `deploy:ftp` and `deploy:ftp-edit` Artisan commands).*

## Configuration

Publish the package configuration file to `config/deploy-ftp.php`:

```bash
php artisan vendor:publish --tag=deploy-ftp-config
```

### Environment Variables (`.env`)

Add your FTP server details to your `.env` file:

```env
FTP_DEPLOY_HOST=ftp.example.com
FTP_DEPLOY_USERNAME=your_username
FTP_DEPLOY_PASSWORD=your_password
FTP_DEPLOY_PORT=21
FTP_DEPLOY_SSL=false
FTP_DEPLOY_ROOT=/public_html
FTP_DEPLOY_TAG=deployed-latest
```

## Usage

### 1. FTP Deployment (`deploy:ftp`)

Run the deployment command:

```bash
php artisan deploy:ftp
```

#### Command Options

| Option | Description |
|---|---|
| `--all` | Deploy all tracked files (useful for initial deployment) |
| `--status` | Deploy modified and untracked files based on `git status` |
| `--from=COMMIT` | Starting Git commit or tag reference to diff from |
| `--to=COMMIT` | Ending Git commit (defaults to `HEAD`) |
| `--dry-run` | Print list of files that would be uploaded without connecting/uploading |
| `--host=HOST` | Override FTP host |
| `--user=USER` | Override FTP username |
| `--password=PASS` | Override FTP password |
| `--port=PORT` | Override FTP port (default: `21`) |
| `--ssl` | Connect using SSL/TLS (FTPS) |
| `--root=PATH` | FTP remote root folder (e.g. `/public_html`) |
| `--tag=TAG` | Git tag to track the last deployed commit (default: `deployed-latest`) |
| `--push` | Push the deployment Git tag to remote Git origin |
| `--exclude=PATH` | Comma-separated list of additional files/directories to exclude |

#### Examples

**Simulate a full deployment (Dry Run):**
```bash
php artisan deploy:ftp --all --dry-run
```

**Deploy uncommitted / modified files from git status:**
```bash
php artisan deploy:ftp --status
```

**Deploy diff between `HEAD~2` and `HEAD`:**
```bash
php artisan deploy:ftp --from=HEAD~2 --to=HEAD
```

### 2. Remote File Editor (`deploy:ftp-edit`)

Edit a file directly on the remote FTP host using `vim` (or any configured editor) and automatically re-upload it when saved:

```bash
php artisan deploy:ftp-edit path/to/remote-file.php
```

If the file path argument is omitted, the command will interactively prompt you to enter the remote file path.

#### Command Options

| Option | Description |
|---|---|
| `file` | Relative path of the remote file to edit |
| `--editor=EDITOR` | The text editor binary to use (default: `vim`) |
| `--host=HOST` | Override FTP host |
| `--user=USER` | Override FTP username |
| `--password=PASS` | Override FTP password |
| `--port=PORT` | Override FTP port (default: `21`) |
| `--ssl` | Connect using SSL/TLS (FTPS) |
| `--root=PATH` | FTP remote root folder (e.g. `/public_html`) |

#### Examples

**Edit a remote file using Vim:**
```bash
php artisan deploy:ftp-edit .env
```

**Edit a remote file using Nano or another editor:**
```bash
php artisan deploy:ftp-edit config/app.php --editor=nano
```

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
