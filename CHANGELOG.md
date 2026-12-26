# Changelog

## 1.1.0, 26 December 2026

**Fixed**
- The site could stop answering after "Download all" on a large set. The ZIP was built inside one request on PHP's test server, which handles one request at a time. ZIPs are now streamed straight from the photos, and the site runs on XAMPP's Apache
- The site and the worker start again by themselves if they stop
- A set that was cut off by a restart continues where it stopped

**New**
- No limit on the number or size of photos, or on ZIP files. Limits can be set in `.env`
- Uploads travel in pieces, so php.ini no longer matters and a dropped connection does not start over
- Downloads can be paused and resumed, and may be larger than 4 GB
- Several photos are cleaned at the same time
- The engine's memory use no longer grows with the number of photos
- `stop.bat` closes everything the app started

## 1.0.0

First version.
