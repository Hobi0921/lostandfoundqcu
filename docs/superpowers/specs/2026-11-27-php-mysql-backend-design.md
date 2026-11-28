# iFind QCU on PHP and MySQL: design (project 1 of 2)

Date: 2026-11-27
Status: approved by the team (2026-11-27), with the changes in "Team changes at approval"

## Team changes at approval (these override anything below that disagrees)

- **The sign-in page is clean:** an email and password form only, with no demo account buttons, no walkthrough cards, and no "Switch demo account" button. Password sign-in therefore moves from project 2 into this project. Sign-up with admin approval stays in project 2.
- **The demo accounts are real accounts in the database**, each with a made-up email and password, used through the normal sign-in form.
  - The emails follow QCU's real formats: students use `lastname.NN-NNNN@qcu.edu.ph`, and staff use `initial.lastname@qcu.edu.ph`.
  - Student IDs in the `25-90NN` range make them easy to spot as demo accounts.
- **Demo passwords stay out of the public GitHub repo.**
  - They live in `config.php`, which is gitignored, as `DEMO_PASSWORDS` (email to password).
  - `seed.php` hashes them with `password_hash()` when it seeds.
  - `config.example.php` shows the format with placeholders.
- **The team's demo accounts.** Passwords live only in `config.php`. The first set was written into this file by mistake and has been changed, so those old values don't work.

  | Name | Email | Role |
  |---|---|---|
  | Ryan Laxamana | `laxamana.25-9001@qcu.edu.ph` | Student |
  | Loa Candaza | `candaza.25-9002@qcu.edu.ph` | Student |
  | Kasther Troi Segarra | `k.segarra@qcu.edu.ph` | Custodian |
  | Christien Jimenez | `c.jimenez@qcu.edu.ph` | Custodian |
  | Jellica Fontanilla | `j.fontanilla@qcu.edu.ph` | Security Guard |
  | Reese Labuni | `r.labuni@qcu.edu.ph` | Administrator |

- **Password sign-in (my calls):**
  - A `signIn(email, password)` action checks the password with `password_verify()`.
  - Both a wrong email and a wrong password give the same message: `Wrong email or password.`
  - Suspended accounts are refused with today's suspended message.
  - After 5 failed tries for one email within 15 minutes, that email is locked for 15 minutes, with the message `Too many tries. Wait 15 minutes and try again.`
  - The failed tries are counted in a small `sign_in_attempt` table.
  - The `user` table gains `password_hash VARCHAR(255) NULL`.
- **Removed from the front end:**
  - `js/demo-data.js` is removed completely, along with `DEMO_GUIDE`, the demo cards, the walkthrough and the switcher.
  - The `demoAccounts` and `signInDemo` actions are dropped.
  - "Testing tools" (Pretend I'm offline, Check permissions, Reset demo data) shows only when `TESTING` is true, so `TESTING` false gives a completely clean UI.
  - The README documents the demo accounts without their passwords and says where the passwords are set.

## Why

At the defense, panelists will use iFind on **their own phones** while the team works on a laptop. That needs one shared, lasting database. Today all data lives in each browser tab's memory and resets on every reload. This project moves iFind onto a real server:
- **PHP 8.2** and **MariaDB 10.4**, both from the team's XAMPP install
- the **demo accounts and sample data stored in the real database**

Project 2, done after this one, adds student sign-up with a school ID photo, administrator approval, and password sign-in.

## Goals

- **Shared data:** every phone and laptop sees the same data, and nothing resets on reload.
- **Same screens:** every existing screen, rule and flow works exactly as it does today, now against MySQL.
- **Rules on the server:** the role rules (`CAN`) and the business rules are enforced in PHP. The browser can't get around them.
- **Demo in the real database:** the six demo accounts, sample items, claims and notifications are seeded into MySQL, and the team can reset them to a clean state before the defense.
- **Phones can connect:** panelists' phones reach the laptop through a public https address made with `cloudflared`.

## Non-goals

- Sign-up, passwords and admin approval (project 2).
- Microsoft sign-in. The `microsoft-sign-in` branch stays unmerged.
- Stored procedures. The team chose to keep the rules in PHP.
- Permanent hosting on the internet. The laptop runs the server during the defense.
- Email or SMS sending.

## Anti-goals (a failure even if it works)

- **A screen changes or breaks.** Menus, the tab bar, the walkthrough, offline intake and the private-details rules must all behave as they do today.
- **Any SQL built by string concatenation with user input.** Every query uses PDO prepared statements.
- **A rule enforced only in JavaScript** while the server allows it.
- **A database password or other secret committed** to git.
- **A visitor reaching** `config.php`, `database/`, `api/lib/`, `uploads/` or `.git` directly over the web.

## Constraints

- XAMPP is already installed at `C:\xampp`, with PHP 8.2.12 (pdo_mysql, fileinfo, mbstring, openssl and json available, but no gd) and MariaDB 10.4.32.
- `cloudflared` is installed.
- There is no Composer. Use plain PHP with no framework and no Composer packages.
- The existing ERD schema is in the old Draft folder (`Downloads\Draft\LostAndFound\database\schema.sql`). It's written for MySQL 8 or MariaDB 10.6+, so it has to be checked on 10.4.
- `storage_code` is renamed to `storage_location`, as decided earlier.
- The front end is the current `index.html`, `css/` and `js/app.js` on `main`.

## Approaches considered

1. **Plain PHP and PDO as a small JSON API (chosen by the team).** The existing screens stay. Each `api.*` function in `js/app.js` becomes a `fetch` to the server, which is how the code was designed to swap.
2. **Laravel.** Rejected. It needs Composer, and it's a lot of framework to explain at the defense.
3. **Rewrite the pages in PHP** (pages generated on the server). Rejected. It throws away the finished screens.

## Decided by the team

- **Language:** PHP.
- **Shape:** approach 1, plain PHP and PDO as a JSON API.
- **Business rules:** live in PHP. Each action runs inside a database transaction. The database keeps its CHECK constraints and its triggers: the audit log, and the two-custodian disposal guard in `trg_custody_bu`.
- **Real database:** panelists use their own phones, so a real database is required.
- **Demo data:** the demo accounts live in the real database.
- **Staff accounts:** created directly by the administrator. That screen is part of project 2.

## How it works

### Folder layout (my calls)

| Path | Contents |
|---|---|
| `index.html`, `css/`, `js/` | the front end, served as today |
| `api/index.php` | the one front controller: `POST api/index.php?action=<name>` with a JSON body |
| `api/lib/` | `db.php` (PDO connection), `auth.php` (session), `permissions.php` (the `CAN` table), and one file per area for the rules, for example `items.php`, `claims.php`, `custody.php`, `matches.php`, `notifications.php` |
| `api/file.php?id=…&kind=…` | serves uploaded files after a permission check |
| `database/schema.sql` | moved from the Draft folder and updated |
| `database/seed.php` | inserts the demo data with dates relative to "now", so the gray hoodie is always overdue and the key always ready |
| `database/reset.php` | drops and rebuilds the database: schema, then seed |
| `config.example.php` (committed) and `config.php` (gitignored) | database host, name, user and password, plus `TESTING` (true turns on demo sign-in, the walkthrough, "Check permissions" and "Reset demo data") |
| `uploads/items/`, `uploads/proofs/`, `uploads/signatures/` | uploaded files, gitignored, never served directly |
| `router.php` | the PHP built-in server's router. It blocks direct access to `config.php`, `database/`, `api/lib/`, `uploads/`, `tests/` and dot-folders. |
| `tests/run.php` | the PHP test runner |

### The API contract

- **Request:** `POST api/index.php?action=<name>`, JSON body, header `X-iFind: 1`. Any request without that header is refused, which blocks cross-site requests along with the SameSite cookie.
- **Response:** `{ "ok": true, "data": … }`, or `{ "ok": false, "error": "<the same plain message the app shows today>" }` with status 400 (rule broken), 401 (not signed in), 403 (permission) or 404.
- **Error text:** the permission error stays exactly `Your account doesn't have permission to do that.`
- **Action names** match today's `api.*` names one to one: `catalog`, `item`, `fileReport`, `syncBuffered`, `myActivity`, `fileClaim`, `notifications`, `unreadCount`, `markRead`, `consoleCounts`, `turnoverQueue`, `registry`, `receiveItem`, `pendingClaims`, `reviewClaim`, `releaseQueue`, `releaseItem`, `matches`, `setMatch`, `disposalQueue`, `approveDisposal`, `hotspots`, `auditLog`, `syncLog`, `lookups`.
- **New actions:** `me`, `signOut`, `demoAccounts` and `signInDemo` (both only when `TESTING`), `checkPermissions` (only when `TESTING`) and `resetDemo` (only when `TESTING`, Administrator only).
- **Port the rules faithfully.** Each action's rules, validations and messages are the ones in today's `js/app.js` (`procFileReport`, `validateReport`, `fileClaim`, `reviewClaim`, `releaseItem`, `approveDisposal`, `reportView`'s private-details rules, `requireSelf`, and so on), ported to PHP. Where the two disagree, today's JavaScript behaviour is the specification.
- **Matching:** the engine (`spGenerateMatches`) is ported to PHP and runs after each report is filed.

### Sign-in and sessions (project 1)

- **Sessions:** PHP sessions. The cookie is HttpOnly and SameSite=Lax, and Secure when the request came over https (the tunnel). `session_regenerate_id(true)` runs on sign-in.
- **`me`:** returns the signed-in user, their role, and **the list of actions their role can do**. The front end's `can()` uses that list, so the PHP `CAN` table is the only source of role rules. It keeps the action names of today's JS table.
- **Signing in:** only the demo-account cards in this project, when `TESTING` is true. `signInDemo(email)` signs in an existing seeded user. Real accounts with passwords come in project 2.
- **Audit:** at the start of every write, set `@app_user_id` and `@app_ip` on the connection so the schema's triggers record who did it.

### Front end changes

- **Data layer:** `js/app.js` loses its in-memory database (`DB`, `insert`, `update`, `find`, `transaction`, `read`, the `proc*` functions, the seed functions). Each `api.*` becomes `post(action, body)`, which returns `data` or throws `Error(error)`. Screens keep calling `api.*` with the same arguments and shapes.
- **No direct database access in views.** These must use `api` calls instead (new actions where needed):
  - `openReceive`, `openRelease` and `startClaim`, which use `reportView`, `find` or `DB`
  - `openItem`'s `userMatches` and `activeClaimOn`
  - the `read-all` action
  - `showLogin`'s user list
- **`js/demo-data.js`** keeps only `DEMO_GUIDE`, the tip text keyed by email. Cards come from `demoAccounts`. "Check permissions" calls `checkPermissions`, and "Switch demo account" calls `signInDemo`.
- **"Reset demo data"** is a new Testing tools button, Administrator only, confirmed first. It reloads the page after the reset.
- **Offline intake** keeps the IndexedDB buffer keyed by email. "Send now" calls `syncBuffered`.
- **Photos, proofs and signatures** are still read in the browser as data URLs. The server decodes them, checks the real type with `finfo` (JPEG, PNG or WebP, and PNG for signatures) and the 2 MB limit, then saves them under `uploads/<kind>/<random hex>.<ext>`. The database keeps the path. Screens show them through `api/file.php`.

### Who can see uploaded files

| File | Who |
|---|---|
| Item photos | any signed-in user |
| Claim proofs | the claimant, plus anyone who can `reviewClaims` |
| Signatures | anyone who can `officeWork` |

### The permission self-check

`checkPermissions` runs today's 46 cases on the server. It switches the acting user in PHP inside one transaction that is always rolled back, then returns `{ passed, failed }`. The "Check permissions" modal looks the same as today.

### Running it

- **Every day:**
  1. Start MySQL in the XAMPP Control Panel.
  2. Run `npm start` (`C:/xampp/php/php.exe -S 127.0.0.1:8000 router.php`).
  3. Open http://localhost:8000.
- **First time and before the defense:** run `npm run db:reset`, which runs `database/reset.php`.
- **At the defense:** run `cloudflared tunnel --url http://127.0.0.1:8000` and share the printed `https://…trycloudflare.com` address, or a QR code of it.
- **Concurrency:** PHP's built-in server answers one request at a time, which is fine for a handful of panelists. If it's too slow on the day, the same folder runs under XAMPP's Apache, with a fallback note in the README.
- **`server.js`** is removed. `package.json` keeps `start`, and gains `db:reset` and `test`.

### Tests

`npm test` runs `C:/xampp/php/php.exe tests/run.php` against a separate database, `ifind_qcu_test`, rebuilt for each run. It has a tiny assert helper and no Composer. It covers:
- all 46 permission cases
- the rules: claim, the reviewer can't review their own claim, release, the two-custodian disposal with the admin view-only, the offline `syncBuffered`, private details by role, and cross-user reads refused

### Docs

- **README:** setup with XAMPP, `npm run db:reset`, `npm start`, the tunnel for the defense, and the Apache fallback.
- **PRODUCT.md:** the "front-end prototype with a mock database" lines now describe a PHP and MySQL build.

## Calls I made (from the builder check; the team can change these)

- **The base is `main`.** Branch from `main`. Ignore the `microsoft-sign-in` branch and its `js/microsoft.js`.
- **The typed-email sign-in on `main` is removed.**
  - On a shared database it would let anyone sign in as anyone just by typing their email, and auto-create accounts.
  - In project 1 the only way in is the demo cards, when `TESTING` is true. With `TESTING` false there's no way in until project 2 adds password sign-in. That's intended, because project 2 follows straight after.
  - Panelists can use the demo cards on their phones in the meantime.
- **"Check permissions" ports every case.** Each of today's 46 cases in `js/demo-data.js` is copied one for one into PHP, with the same labels, so the modal reads the same. `tests/run.php` runs the same list.
- **Photos skip the `X-iFind` header.** `GET api/file.php` is exempt, because an `<img>` request can't send custom headers. It still requires the session and the per-file permission check. Every `POST` to `api/index.php` still requires the header.
- **One timezone, Asia/Manila, everywhere.**
  - PHP runs `date_default_timezone_set('Asia/Manila')`.
  - Each database connection runs `SET time_zone = '+08:00'`.
  - Dates are stored as local `DATETIME` and `DATE`. "Overdue" is decided by the server, and the front end only displays it, so the screen and `trg_custody_bu` always agree.
- **Secure cookies behind the tunnel.** The session cookie gets `Secure` when `HTTPS` is set, or when `X-Forwarded-Proto: https` arrives from `127.0.0.1` (cloudflared runs on the same laptop). That header is trusted from no other address.
- **Reset only touches its own databases.**
  - `reset.php` connects with the user in `config.php` (the XAMPP default is `root` with no password).
  - It drops and recreates only the database named in `config.php`.
  - `tests/run.php` does the same for `ifind_qcu_test`.
  - Neither ever touches any other database.

## Left to the builder

- The exact split of files under `api/lib/`.
- The JSON field names of new read actions, as long as screens get the shapes they use today.
- How `seed.php` maps the current `seedDemoData` records. Same people, items, claims, notifications and relative ages.
- The order of work.
