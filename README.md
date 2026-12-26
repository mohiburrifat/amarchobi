# AmarChobi

**Take the studio's logo off photos you paid for.**

You pay for wedding or event photography, and every picture comes back with the studio's logo in the corner. AmarChobi finds that logo in the whole folder and repaints what is behind it. It runs on your own computer or server, visitors need no account, and photos are never sent to another company.

Built with Laravel 12, MySQL and a small Python engine. Made for XAMPP on Windows, works on Linux too.

![AmarChobi home page with a before and after photo](docs/home.jpg)

## What it does

- **Takes everything at once.** Thousands of photos, whole folders and ZIP files of any size, in one go
- **Reads links.** Google Drive folders, Google Photos albums, Dropbox, or direct links to photos
- **Finds the logo by itself**, in any corner, along an edge or in the centre
- **Asks when it is unsure.** You can also circle a logo with a finger or a mouse
- **Shows before and after** with a line you drag across the photo
- **Downloads one photo or all of them.** A broken download continues where it stopped
- **Survives a restart.** Close the computer halfway and it carries on the next time you start it
- **Admin page** with IP address, city and country, device, browser, pages visited and CSV export
- **Deletes photos by itself** after 24 hours
- Works on phones, tablets and computers

| Compare on a phone | Visitor log |
| --- | --- |
| ![Before and after slider on a phone](docs/compare.jpg) | ![Admin page with made-up visitors](docs/admin.jpg) |

## Install on Windows with XAMPP

You need [XAMPP with PHP 8.2](https://www.apachefriends.org/) and [64-bit Python 3.10 to 3.13](https://www.python.org/downloads/).

1. Download `amarchobi-v1.1.0.zip` from [**Releases**](../../releases/latest) and unzip it. Laravel is already inside, so you do not need Composer.
2. Start **MySQL** in the XAMPP control panel.
3. Double-click **`setup.bat`**. It installs the engine, creates the database and asks for your admin email and password.
4. Double-click **`start.bat`**. The site opens at <http://localhost:8000>

| | |
| --- | --- |
| Admin page | <http://localhost:8000/admin> |
| From a phone | Same Wi-Fi, then `http://YOUR-PC-IP:8000`. Allow Apache if Windows Firewall asks |
| Stop | Double-click `stop.bat` |

If setup says ZIP support is off, open `C:\xampp\php\php.ini`, change `;extension=zip` to `extension=zip`, save, and run `setup.bat` again.

`start.bat` runs a private copy of XAMPP's Apache on port 8000. Your other XAMPP sites and settings are not changed.

<details>
<summary><b>Install from the source code</b></summary>

Needs [Composer](https://getcomposer.org/). `setup.bat` runs it for you.

```bash
git clone https://github.com/mohiburrifat/amarchobi.git
cd amarchobi
setup.bat
start.bat
```
</details>

<details>
<summary><b>Install on Linux</b></summary>

```bash
git clone https://github.com/mohiburrifat/amarchobi.git && cd amarchobi
composer install --no-dev --optimize-autoloader
python3 -m venv engine/.venv && engine/.venv/bin/pip install -r engine/requirements.txt
cp .env.example .env          # then fill in the DB_ lines
php artisan key:generate
php artisan amarchobi:install
```

Point Apache or Nginx at `public/`, keep `php artisan queue:work --timeout=0` alive with Supervisor, and run `php artisan schedule:run` from cron every minute. The web server's user must be able to write to `storage` and `bootstrap/cache`.
</details>

## Settings

They live in `.env`. Run `stop.bat` and `start.bat` after a change.

| Setting | Default | What it does |
| --- | --- | --- |
| `PHOTO_LIMIT` | `0` | Photos per set. `0` means no limit |
| `FILE_LIMIT_MB` | `0` | Size of one photo. `0` means no limit |
| `KEEP_FREE_MB` | `2048` | Uploads are refused when the disk has less room than this |
| `KEEP_HOURS` | `24` | When photos are deleted |
| `KEEP_VISITS_DAYS` | `90` | When visitor records are deleted |
| `GOOGLE_API_KEY` | empty | Makes Google Drive folders dependable |
| `IP_LOOKUP` | `true` | Finds the city and country of an IP through ipwho.is. `false` keeps addresses on your server |
| `TRUSTED_PROXIES` | empty | `*` only behind Cloudflare or your own proxy |

**Google Drive key.** Without one, the app reads Google's public folder list, which Google can change at any time. For a dependable setup, open the [Google Cloud console](https://console.cloud.google.com/), create a project, enable the Google Drive API, create an API key restricted to that API, and paste it into `GOOGLE_API_KEY`. Folders must be shared as "Anyone with the link".

## How it finds a logo

A studio stamps the same logo in the same place on every photo, while the pictures change. AmarChobi takes the median of the edges across the folder. The pictures cancel out and the logo is what remains. Every photo is then checked for that logo before it is touched, and portrait shots and crops are searched for it at other sizes.

With fewer than four different photos there is nothing to compare, so the app circles lettering near the edges and asks you first.

The [MI-GAN](https://github.com/Picsart-AI-Research/MI-GAN) network then repaints only the logo's pixels. Files keep their size, color profile and metadata, including any photographer credit.

**How long it takes.** Around 1 to 6 seconds per photo on an ordinary processor, depending on size. No graphics card is needed.

## What it does not do

- Photos covered edge to edge in watermarks are refused. That is how unpaid proofs and stock pictures are marked
- Repainting is a very good guess, not the lost pixels. Small traces can show on busy backgrounds or when a logo covers a face
- OneDrive, WeTransfer, MEGA and iCloud do not let other sites open their folders. Download those as a ZIP and add the ZIP

## Fair use

Use it on photos you paid for or have permission to edit. Paying for a shoot does not always give you every right in the pictures, so check your agreement. Asking the studio for clean copies is often the quickest way.

## Before you put it online

- Set `APP_ENV=production`, a real `APP_URL`, HTTPS, and a MySQL user with a password
- Set `PHOTO_LIMIT` and `FILE_LIMIT_MB`. With no limits, one stranger can fill your disk
- Use a VPS. Most shared cPanel hosting cannot run the Python engine or a permanent worker

## Problems

| What you see | What to do |
| --- | --- |
| The database did not answer | Start MySQL in XAMPP, then `start.bat` again |
| Photos stay on "Waiting to start" | The worker window was closed. Run `stop.bat`, then `start.bat` |
| The site does not open | Look in `storage\logs\web.log`. Another program may be using port 8000 |
| A Google Drive folder is empty | Share it as "Anyone with the link", and add a `GOOGLE_API_KEY` |

## Where things are

| Path | What |
| --- | --- |
| `engine/cleaner.py` | Finds and removes logos |
| `app/Services/ZipStream.php` | Sends large ZIP downloads that can resume |
| `app/Services/LinkFetcher.php` | Google Drive, Google Photos, Dropbox, plain links |
| `app/Services/SafeHttp.php` | Stops links that point into a private network |
| `app/Jobs/CleanBatch.php` | One set of photos from start to finish |
| `app/Http/Controllers/AdminController.php` | Visitor log |
| `public/css`, `public/js` | The interface, with no build step |

Changes in each version are in [CHANGELOG.md](CHANGELOG.md).

## Credits

[Laravel](https://laravel.com) (MIT), [MI-GAN](https://github.com/Picsart-AI-Research/MI-GAN) by Picsart AI Research (MIT), text detection from [PaddleOCR](https://github.com/PaddlePaddle/PaddleOCR) (Apache 2.0), Figtree and Bricolage Grotesque (OFL). Dahlia photo by [vultilion](https://www.flickr.com/photos/vultilion/6056698931/) (CC BY 2.0), with a made-up logo added.

Made by [Mohibur Rahman Rifat](https://github.com/mohiburrifat).
