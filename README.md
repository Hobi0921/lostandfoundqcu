# iFind QCU

Lost and found system for Quezon City University: a PHP 8.2 JSON API over MySQL (XAMPP's MariaDB), with a plain HTML, CSS and JavaScript front end.

## Setup
Clone `main`. After pulling later updates, run `npm run db:migrate`. If XAMPP is not at `C:\xampp`, change the paths in `package.json`.

Needs XAMPP installed at `C:\xampp` (PHP 8.2) and Node.js (npm only runs the scripts, so there is nothing to `npm install`).

1. Start MySQL in the XAMPP Control Panel.
2. Copy the config: `copy config.example.php config.php`.
3. Open `config.php` and replace every `set-me` with a password. If your MySQL login is not `root` with no password, edit `db` too.
4. `npm run db:reset`
5. `npm start`, then open http://localhost:8000.

`config.php` is not in git. If it is missing, every page shows a generic error and the PHP error log says `config.php is missing`.
Optional, before the defense: `powershell -ExecutionPolicy Bypass -File database\make-app-user.ps1` gives the app its own database user (instead of `root`) and limits MariaDB to this PC. Restart MySQL in XAMPP afterwards.

## Commands
- `npm run db:reset` rebuilds the `ifind_qcu` database with the demo data. It does not delete photos already in `uploads/`.
- `npm run db:migrate` adds anything a newer version needs (such as the password-reset column) to an existing database without deleting accounts. Run it after pulling an update, instead of `db:reset`.
- `npm start` serves the app at http://localhost:8000.
- `npm test` runs the tests against a separate `ifind_qcu_test` database, so demo data is never touched.

## Demo accounts
| Name | Email | Role |
|---|---|---|
| Ryan Laxamana | laxamana.25-9001@qcu.edu.ph | Student |
| Loa Candaza | candaza.25-9002@qcu.edu.ph | Student |
| Kasther Troi Segarra | k.segarra@qcu.edu.ph | Custodian |
| Christien Jimenez | c.jimenez@qcu.edu.ph | Custodian |
| Jellica Fontanilla | j.fontanilla@qcu.edu.ph | Security Guard |
| Reese Labuni | r.labuni@qcu.edu.ph | Administrator |

Passwords are in `config.php` (not in git).

Disposal needs two different custodians: sign in as Kasther Troi Segarra, approve, sign out, then sign in as Christien Jimenez.


Forgotten passwords: the person shows their school ID at the MIS Office. The administrator opens the Passwords tab, enters their email, and gives them the temporary password it shows once. It only works for choosing a new password. Anyone signed in can also use "Change password" in the menu. There are no emails: the app has no mail server.
New students use "Create account" on the sign-in page (email, school ID number, password and a photo of their school ID). The account cannot sign in until Reese Labuni approves it in the Sign-ups tab, which shows the ID photo. Rejecting a request deletes it and the photo.

## Testing tools
While `'testing' => true` in `config.php`, the sidebar shows "Testing tools":
- "Pretend I'm offline".
- "Check permissions" tries every blocked action as the wrong role and lists what passed or failed.
- "Reset demo data" (administrators only) restores the demo data and signs you out. Other people stay signed in.

## Defense
Full runbook, demo script and likely questions: [docs/DEFENSE.md](docs/DEFENSE.md).

1. `npm run db:reset`
2. Set `'testing' => false` in `config.php` for the clean UI, then reload the page. This also turns off Check permissions and Reset demo data, so `npm run db:reset` is then the only reset.
3. `npm start`
4. In a second terminal: `cloudflared tunnel --url http://127.0.0.1:8000`
5. Share the `https://<random>.trycloudflare.com` address it prints, or a QR code of it. The address changes on every run, so make the QR on the day.

Use `127.0.0.1`, not `localhost`: the built-in server listens on IPv4 only.

## Apache fallback
`npm start` uses PHP's built-in server, which handles one request at a time. If that is too slow, serve the folder through XAMPP Apache instead:

1. Link the folder into htdocs: `mklink /J C:\xampp\htdocs\ifind <path to this folder>`.
2. Start Apache. The app is at http://localhost/ifind/.
3. Tunnel it: `cloudflared tunnel --url http://127.0.0.1:80`, and share `https://<random>.trycloudflare.com/ifind/`.

The committed `.htaccess` files block `config.php`, `config.example.php`, `router.php`, dot-folders such as `.git`, and everything in `api/lib`, `database`, `tests` and `uploads` (photos are served through `api/file.php`). They do nothing under `npm start`, where `router.php` does the blocking. If the rules do not work, check `AllowOverride All` for htdocs in `httpd.conf`.
