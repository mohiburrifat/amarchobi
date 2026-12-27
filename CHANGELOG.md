# Changelog

## 1.2.0, 27 December 2026

**Fixed**
- The admin page gave a 500 error on a stock XAMPP install. The disk figure used Laravel's `Number::fileSize()`, which needs PHP's `intl` extension, and XAMPP ships it switched off. Sizes are now worked out in `app/Services/Bytes.php` with no extension needed

**New**
- Select a logo by dragging a box over it. Boxes can be moved, resized by a corner, nudged with the arrow keys and removed one at a time, up to six on one photo
- While you select, the photo dims outside your boxes, each box shows its size in pixels, and a loupe follows the pointer so a fingertip does not hide the logo
- An About page, linked from the top bar and the footer

**Changed**
- The hand-drawn loop around a logo is now a rectangle with crop-mark corners, the same mark whether the app found the logo or you selected it
- On a phone the photo in the viewer sits with its controls instead of floating in the middle of the dark, and handles near the frame edge are no longer cut off
- Escape leaves the selection first and closes the photo only on a second press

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
