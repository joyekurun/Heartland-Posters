# Poster to Print: review page

A private review page for The Word Collection posters, hosted on albertprinting.ca. The pastor opens one link, enters a PIN, scrolls through the posters, taps any poster to zoom in, and approves it or asks for changes. Each submission emails you, and `results.php` lists every decision and comment.

## Files

| File | What it does |
| --- | --- |
| `index.php` | The PIN screen and the poster gallery |
| `api.php` | Saves a decision or comment and sends the email |
| `image.php` | Serves poster images, only after the PIN is entered |
| `results.php` | Your password-protected results page |
| `config.php` | PIN, admin password, email and site address: edit before uploading |
| `posters.php` | The list of posters: number, title, verse, description, file name |
| `images/posters/` | Put one JPG per poster here, named as in `posters.php` |
| `images/logo.svg` | The Albert Printing logo |
| `data/` | Saved feedback (created automatically, never shown to the web) |

## Set up on cPanel

1. In `config.php`, set `reviewer_pin` (the pastor's PIN), `admin_password` (yours), and `base_url` (the folder's full web address).
2. In cPanel › File Manager, open `public_html` and create a folder with a name that's hard to guess, for example `review-8f3k2`.
3. Upload the zip into that folder and choose **Extract**.
4. Make sure the `data` folder can be written to (permissions `755`; most cPanel hosts are fine as they are).
5. Visit `https://albertprinting.ca/review-8f3k2/`, enter the PIN and check that a poster opens and a test approval arrives by email.
6. Open `https://albertprinting.ca/review-8f3k2/results.php` with your admin password to see the test, then delete `data/feedback.php` to clear it before sending the link to the pastor.

## Add or update a poster

Export the poster from Illustrator as a JPG or PNG at 150 ppi (Export As, Use Artboards) and upload it to `images/posters/` with the file name listed in `posters.php`, such as `01-bethlehem-gazette.jpg` or `01-bethlehem-gazette.png`. Portrait and landscape posters both work: landscape ones show two columns wide. It appears in the gallery straight away. Thumbnails are made automatically.

To change a title or description, edit `posters.php`.

## Security notes

- The folder is hidden from search engines, and directory listings are off.
- Posters and saved feedback can only be reached through the PIN-protected pages.
- After 8 wrong PINs or passwords, that device is locked out for 15 minutes.
- If emails don't arrive, check your spam folder, and make sure `mail_from` is an address on albertprinting.ca.
