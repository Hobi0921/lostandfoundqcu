# Defense runbook

## Day before
1. `git pull` on `main`, then `npm run db:migrate`, then `npm test` (expect `65 passed, 0 failed`).
2. Start MySQL in XAMPP. Run the whole demo once (below) on the demo laptop.
3. Optional hardening: `powershell -ExecutionPolicy Bypass -File database\make-app-user.ps1`, restart MySQL.
4. Record a 2-minute screen recording of the demo. It is the backup if everything else fails.

## Just before
1. MySQL running. `npm run db:reset` (clean demo data).
2. `config.php`: `'testing' => false`.
3. `npm start`, then in a second terminal `cloudflared tunnel --url http://127.0.0.1:8000`.
4. Open the `trycloudflare.com` address on a phone and sign in. Make the QR code now: the address changes on every run.
5. Dead tunnel? Present from `http://127.0.0.1:8000` on the demo laptop, or join everyone to a phone hotspot and use the laptop's LAN address.

Demo passwords are in `config.php`. Share them with groupmates privately, never in git.

## Demo script (about 8 minutes)
1. **Student** (Ryan Laxamana): search for an item, open it, file a claim.
2. **Student sign-up**: "Create account" with an ID photo. It cannot sign in yet.
3. **Administrator** (Reese Labuni): Sign-ups tab, check the ID photo, approve. Passwords tab: reset a password, show the one-time temporary password, sign in with it and choose a new one.
4. **Custodian** (Kasther Troi Segarra): log a found item, review the claim, queue an item for disposal, approve, sign out.
5. **Second custodian** (Christien Jimenez): approve the same disposal. Point out that one person cannot do both.
6. **Security guard** (Jellica Fontanilla): show what the role can and cannot do.

## Photos for the demo items
Put images in `database/seed-photos/` named after the item, as `.jpg`, `.png` or `.webp`, then run `npm run db:reset`:
`umbrella`, `calculator`, `id-lanyard`, `hoodie`, `tumbler`, `usb`, `motorcycle-key`, `wallet`, `lost-tumbler`, `lost-earbuds`.
Missing names are skipped. Commit the images so groupmates get them too. New reports made in the app take photos through the form (JPG, PNG or WebP, 2 MB max).

## Likely questions
- **Why PHP and plain JavaScript?** Runs on XAMPP, which the school PCs and our laptops already have. No build step, nothing to install.
- **How are roles enforced?** On the server. Every API action checks the role, and the front end only hides buttons. The "Check permissions" tool (with `testing` on) tries every blocked action as the wrong role.
- **How are passwords stored?** Hashed with PHP `password_hash`. The admin reset gives a temporary password shown once, and the user must replace it at sign-in.
- **SQL injection?** Queries use prepared statements.
- **Sessions?** `httponly`, `samesite=Lax` cookies, and sign-in attempts are rate-limited per email.
- **Why two custodians for disposal?** So no single person can dispose of an item alone.
- **Audit trail?** Database triggers record who changed what, using the signed-in user's id.
- **Forgot password with no email?** Show the school ID at the MIS Office. The app has no mail server.

## Limits to state yourselves
- PHP's built-in server handles one request at a time. The Apache fallback at the bottom of this file fixes this.
- No email or SMS notifications.
- Demo-scale data only, and the public link is a temporary tunnel.

## Apache fallback
`npm start` handles one request at a time. If it is too slow, serve the folder through XAMPP Apache:
1. `mklink /J C:\xampp\htdocs\ifind <path to this folder>`
2. Start Apache. The app is at http://localhost/ifind/
3. `cloudflared tunnel --url http://127.0.0.1:80`, then share `https://<random>.trycloudflare.com/ifind/`

The `.htaccess` files block `config.php`, `router.php`, dot-folders, and `api/lib`, `database`, `tests` and `uploads`. If the rules do not work, check `AllowOverride All` for htdocs in `httpd.conf`.
