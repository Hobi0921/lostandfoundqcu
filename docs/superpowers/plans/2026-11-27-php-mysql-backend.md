# PHP and MySQL Backend Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move iFind QCU from the in-browser mock database to a PHP 8.2 JSON API on XAMPP's MariaDB, with password sign-in and the demo accounts stored in the real database, so panelists' phones share one lasting database.

**Architecture:**
- `api/index.php` is the single front controller. It maps `?action=<name>` to `action_<name>(PDO $db, ?array $actor, array $in)` functions in `api/lib/*.php`.
- Each action enforces the PHP `CAN` table and runs its rules in a transaction using PDO prepared statements.
- `js/app.js` keeps its screens. It replaces its in-memory database with `post(action, body)` calls, and takes its role rules from the `me` action.

**Tech Stack:** PHP 8.2.12 (`C:/xampp/php/php.exe`) and MariaDB 10.4.32 (XAMPP), with PDO, no framework and no Composer. The browser side is plain JavaScript. The dev server is the PHP built-in server with `router.php`, and `cloudflared` provides the public tunnel.

**Spec:** `docs/superpowers/specs/2026-11-27-php-mysql-backend-design.md`. Read its "Team changes at approval" section first. It overrides the rest.

## Global Constraints

- **Language and dependencies:** plain PHP 8.2, PDO, and nothing installed via Composer or npm. Every SQL statement with input uses prepared statements, with no string-built SQL.
- **Rules in PHP:** the business rules live in PHP. The database keeps the CHECK constraints and the triggers from the Draft schema, renamed for `storage_location`.
- **Error copy (exact):**
  - permission: `Your account doesn't have permission to do that.`
  - sign-in: `Wrong email or password.`
  - lockout: `Too many tries. Wait 15 minutes and try again.`
  - every other rule message: exactly as in today's `js/app.js`
- **Lockout:** 5 failed tries per email in 15 minutes locks that email for 15 minutes.
- **Timezone:** Asia/Manila everywhere. PHP uses `date_default_timezone_set('Asia/Manila')`, and every connection runs `SET time_zone = '+08:00'`.
- **Request format:** every POST needs the header `X-iFind: 1`. `GET api/file.php` is exempt, but still checks the session and the file's permission.
- **Session cookie:** HttpOnly, SameSite=Lax, and Secure when `HTTPS` is on, or when `X-Forwarded-Proto: https` arrives from `127.0.0.1`. `session_regenerate_id(true)` runs on sign-in.
- **Secrets:** `config.php` is gitignored and holds the DB settings, `testing` and `demo_passwords`. `config.example.php` is committed, with placeholders. No real password ever goes into git.
- **Demo accounts and IDs:** user IDs 1 to 6, in this order. Emails and roles are as in the spec's table, and passwords come only from `config.php`.
  1. Ryan Laxamana, Student, `laxamana.25-9001@qcu.edu.ph`
  2. Loa Candaza, Student, `candaza.25-9002@qcu.edu.ph`
  3. Kasther Troi Segarra, Custodian, `k.segarra@qcu.edu.ph`
  4. Christien Jimenez, Custodian, `c.jimenez@qcu.edu.ph`
  5. Jellica Fontanilla, Security Guard, `j.fontanilla@qcu.edu.ph`
  6. Reese Labuni, Administrator, `r.labuni@qcu.edu.ph`
- **Clean sign-in page:** an email and password form, with no demo cards, no walkthrough and no switcher. "Testing tools" appears only when `me` reports `testing: true`.
- **Same screens:** every existing screen behaves as today. Where the PHP and today's JS disagree, today's JS behaviour wins.
- **Commits:** no attribution trailers in commit messages.

## Review Focus

1. **A session cookie arriving after a reset re-seeded the database.** The user must be signed out cleanly, never shown another person's data. Covered in Task 2: `current_actor` returns null when the session's user is missing or has a different email.
2. **Uploading a file that is renamed to `.jpg` but is really HTML or PHP.** It must be refused, and must never be stored or served. Covered in Task 3: an upload test with a PHP payload labelled `image/jpeg` expects `Only JPG, PNG or WebP images up to 2 MB.`
3. **A phone on mobile data, reached through the tunnel.** Sign-in must still work, meaning the cookie is set over https behind the proxy. Covered in Task 2: `cookie_secure()` with `REMOTE_ADDR=127.0.0.1` and `HTTP_X_FORWARDED_PROTO=https` returns true, and returns false from any other address.
4. **Two staff reviewing the same claim at once.** Only one review may land. Covered in Task 4: `reviewClaim` locks the row `FOR UPDATE`, and reviewing an already-reviewed claim expects `This claim was already reviewed.`
5. **MySQL stopped when someone opens the app.** The screen must show "This page could not load" with a message, never a PHP warning page. Covered in Task 2: `handle_request` maps a `PDOException` from the DB factory to 503 with `The database is not running. Start MySQL in XAMPP.`

---

### Task 1: Database schema, config, reset and seed

**Files:**
- Create:
  - `database/schema.sql`, copied from `C:/Users/rosal/Downloads/Draft/LostAndFound/database/schema.sql`, then updated
  - `database/seed.php`
  - `database/reset.php`
  - `config.example.php`
  - `api/lib/db.php`
  - `tests/lib.php`
  - `tests/run.php`
- Modify:
  - `.gitignore`, adding `config.php` and `uploads/`
  - `package.json`, adding scripts `db:reset` (`C:/xampp/php/php.exe database/reset.php`) and `test` (`C:/xampp/php/php.exe tests/run.php`)
- Local only: create `config.php` from the example with the demo passwords the controller gives you. Never commit it.

**Interfaces:**
- Produces:
  - `config.php` returns an array `['db' => ['host','port','name','user','pass'], 'test_db_name' => 'ifind_qcu_test', 'testing' => bool, 'demo_passwords' => [email => password]]`.
  - `db(?string $name = null): PDO` is a singleton per database name. It reads `config.php`, and uses `ERRMODE_EXCEPTION` and `FETCH_ASSOC`, utf8mb4, and `SET time_zone='+08:00'`.
  - `reset_database(string $name): void` drops and creates `$name`, runs `schema.sql` (handling the `DELIMITER //` trigger blocks) and then `seed(db($name))`. It throws for any `$name` other than the config's `db.name` or `test_db_name`.
  - `seed(PDO $db): void`
  - `tests/lib.php`:
    - `test(string $name, callable $fn)`
    - `assert_eq($actual, $expected, string $msg = '')`
    - `assert_throws(callable $fn, int $status, string $message)`
    - `fresh_db(): PDO`, which resets `ifind_qcu_test`
    - `actor(PDO $db, int $userId): array`, the user row plus `role_name`
    - `run_tests(): int`, which prints `N passed, M failed` and returns the exit code

- [ ] **Step 1: Write the failing tests** in `tests/run.php`, test group "seed":
  - After `fresh_db()`, `SELECT user_id, institutional_email, role_id FROM user ORDER BY user_id` returns exactly the six demo accounts, with IDs 1 to 6 and roles 1, 1, 3, 3, 4, 5.
  - Each has a `password_hash` where `password_verify(<config password>, hash)` is true.
  - The seed holds the same records as today's `seedDemoData` in `js/demo-data.js` on `main`, with the new emails. That's ten reports:
    - Black folding umbrella
    - Casio scientific calculator
    - QCU ID with blue lanyard
    - Gray hoodie
    - Green stainless tumbler
    - USB flash drive
    - Motorcycle key with red keychain
    - Brown leather wallet
    - Green tumbler (lost)
    - Wireless earbuds case (lost)

    The claims, answers, retrieval log, match suggestion and notifications are the same too.
  - The Gray hoodie's custody has `retention_deadline < CURDATE()`.
  - The motorcycle key's claim is `approved`.
  - The flash drive's claim is `pending`.
  - Every `custody_record.storage_location` is `'storage locker, New Academic Building'`.
  - `reset_database('mysql')` throws.
- [ ] **Step 2: Run the tests and confirm they fail**

  Start MySQL in XAMPP first, then run `npm test`. Expected: it fails, because the functions aren't defined.
- [ ] **Step 3: Implement**

  **`schema.sql` changes:**
  - Add `password_hash VARCHAR(255) NULL` to `user`.
  - Add `CREATE TABLE sign_in_attempt (attempt_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(255) NOT NULL, attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_attempt (email, attempted_at)) ENGINE=InnoDB`.
  - Rename `storage_code` to `storage_location VARCHAR(100) NOT NULL`, with `idx_custody_location`, and update `trg_custody_ai`'s JSON key.
  - Remove the `DROP/CREATE DATABASE` and `USE` lines, because `reset.php` creates the database.
  - Keep the triggers, the CHECKs, the reference data and its order.

  **Seed:**
  - Use dates relative to now, matching `daysAgo(n)` in today's demo data.
  - Hash each password with `password_hash($pw, PASSWORD_DEFAULT)`.
  - The demo signature is an empty string, as today.

  **Running `reset.php` from the command line** resets the config's `db.name` and prints `Reset <name>: 6 accounts, 10 reports.`

  **MariaDB 10.4:** if any statement fails there, adapt it and note what changed in the report.
- [ ] **Step 4: Run the tests and confirm they pass.** Run `npm test`, expecting `… passed, 0 failed`. Then run `npm run db:reset`, expecting `Reset ifind_qcu: 6 accounts, 10 reports.`
- [ ] **Step 5: Commit** the schema, seed, reset, `db.php`, the tests, `config.example.php`, `.gitignore` and `package.json`. **Never `config.php`.**

---

### Task 2: Front controller, router, sessions, sign-in and permissions

**Files:**
- Create:
  - `api/index.php`
  - `api/lib/http.php`
  - `api/lib/auth.php`
  - `api/lib/permissions.php`
  - `router.php`
- Modify:
  - `package.json`, setting `start` to `C:/xampp/php/php.exe -S 127.0.0.1:8000 router.php`
  - `tests/run.php`
- Delete: `server.js`.

**Interfaces:**
- Consumes: `db()` and `config.php` from Task 1.
- Produces:
  - `class ApiError extends Exception { __construct(int $status, string $message) }` and `const DENIED = "Your account doesn't have permission to do that.";`
  - `const CAN = [...]`, with exactly today's JS table:
    - `reportLost`, `logFound`, `claim`, `myItems`, `officeWork`, `seePrivate`, `reviewClaims`, `reviewMatches`, `viewDisposal`, `approveDisposal`, `auditLog`
    - roles listed by name
  - Permission helpers:
    - `can(?array $actor, string $action): bool`
    - `require_can(?array $actor, string $action): void`, which throws `ApiError(401, 'Sign in first.')` with no actor, and otherwise `ApiError(403, DENIED)`
    - `require_actor(?array $actor): array`
    - `actions_for_role(string $role): array`
  - `current_actor(PDO $db): ?array` reads `$_SESSION['user_id']` and `$_SESSION['email']`. It returns null, and clears the session, if the row is missing, the email differs or the account is suspended.
  - `cookie_secure(array $server): bool`
  - Session actions:
    - `action_signIn(PDO $db, ?array $actor, array $in): array` returns the same shape as `me`.
    - `action_signOut(...): null`
    - `action_me(...): array`, which returns `['user' => ?array without password_hash, 'role' => ?string, 'can' => string[], 'testing' => bool]`
  - `set_audit_context(PDO $db, ?int $userId, string $ip): void`
  - `handle_request(array $server, string $body, callable $dbFactory): array` returns `[int $status, array $payload]`.
    - It requires the `X-iFind` header on POST, decodes the JSON (an empty body is `[]`), and dispatches through the `ACTIONS` map (action name to function name).
    - `ApiError` becomes its status, and `PDOException` from `$dbFactory` becomes 503 `The database is not running. Start MySQL in XAMPP.`
    - Any other `Throwable` becomes 500 `Something went wrong. Try again.`, with the detail written to `error_log` only.
    - `api/index.php` calls it and echoes the JSON.

- [ ] **Step 1: Write the failing tests**, test group "auth":
  - **A correct password:** `action_signIn` with Ryan's email and his config password returns `user.user_id === 1`, `role === 'Student'` and a `can` list of exactly `reportLost`, `logFound`, `claim` and `myItems` (in any order). There's no `password_hash` key.
  - **Same message for wrong email and wrong password:** a wrong password, and separately an unknown email, both throw `ApiError(400, 'Wrong email or password.')`.
  - **Lockout:** 5 wrong tries, then the correct password, throws `ApiError(429, 'Too many tries. Wait 15 minutes and try again.')`. After moving those attempts 16 minutes into the past, the correct password works.
  - **Email in any case:** `'LAXAMANA.25-9001@QCU.EDU.PH'` with the right password signs in.
  - **Suspended:** with Ryan's `account_status` set to `suspended`, the right password throws `ApiError(403, 'This account is suspended. Contact the MIS Office.')`.
  - **`can()`:** `can(actor(6), 'approveDisposal') === false` and `can(actor(3), 'approveDisposal') === true`.
  - **`cookie_secure()`:**
    - `['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_PROTO'=>'https']` gives true
    - `['REMOTE_ADDR'=>'10.0.0.5','HTTP_X_FORWARDED_PROTO'=>'https']` gives false
    - `['HTTPS'=>'on']` gives true
  - **Stale session:** with `$_SESSION = ['user_id'=>1,'email'=>'someone.else@qcu.edu.ph']`, `current_actor` returns null.
  - **`handle_request`:**
    - a POST without `X-iFind` returns `[400, ['ok'=>false,'error'=>'Bad request.']]`
    - a `$dbFactory` that throws `PDOException` returns status 503 with the "database is not running" message
- [ ] **Step 2: Run `npm test` and confirm the "auth" group fails.**
- [ ] **Step 3: Implement** the interfaces above.
  - `router.php` returns 404 for `config.php`, anything under `database/`, `api/lib/`, `uploads/` or `tests/`, and any path segment starting with `.`. Otherwise it returns `false`, so the built-in server serves files and runs `api/index.php` and `api/file.php`.
  - Failed sign-ins are recorded in `sign_in_attempt`, and a successful one deletes that email's rows.
- [ ] **Step 4: Run `npm test` (all pass), then check it by hand**
  1. Run `npm start`.
  2. `curl -s -X POST -H "X-iFind: 1" -H "Content-Type: application/json" -d "{}" "http://127.0.0.1:8000/api/index.php?action=me"` should give `{"ok":true,"data":{"user":null,…,"testing":true}}`.
  3. `curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/config.php` should give `404`.
- [ ] **Step 5: Commit.**

---

### Task 3: Student-side actions, uploads and matching

**Files:**
- Create:
  - `api/lib/items.php`: `lookups`, `catalog`, `item`, `fileReport`, `syncBuffered`, `myMatches`, `myActiveClaim`, and the helpers `report_view()`, `validate_report()`, `generate_matches()`
  - `api/lib/claims.php`: `fileClaim`, `myActivity`
  - `api/lib/notifications.php`: `notifications`, `unreadCount`, `markRead`, `markAllRead`, and the helpers `notify()`, `notify_roles()`
  - `api/lib/uploads.php`: `save_upload(string $dataUrl, string $kind, array $allowedMimes): string`
- Modify: `api/index.php` (the `ACTIONS` map) and `tests/run.php`.

**Interfaces:**
- Consumes: Task 2's helpers.
- Produces actions with the **same names, inputs, JSON shapes and messages as today's `api.*`** in `js/app.js` on `main`:
  - `report_view(PDO $db, array $row, ?array $viewer): array` gives the same fields and private-details rules as today's `reportView`.
    - `photos[].file_path` becomes `api/file.php?kind=item&id=<photo_id>`.
  - **New read actions**, needed because views used to read the in-memory database directly:
    - `myMatches()` returns today's `userMatches(me)` shape
    - `myActiveClaim({reportId})` returns today's `activeClaimOn` result or null
    - `markAllRead()` marks all of the actor's notifications as read
  - `save_upload` decodes a `data:` URL, checks the `finfo` MIME against the list and the size at most 2 MB, writes `uploads/<kind>/<32 hex chars>.<ext>`, and returns the relative path. Anything else throws `ApiError(400, 'Only JPG, PNG or WebP images up to 2 MB.')`.

- [ ] **Step 1: Write the failing tests**, test group "student", using today's messages:
  - **`catalog`:** with no filter, as Ryan, it returns exactly these found items, in any order: Black folding umbrella, Casio scientific calculator, QCU ID with blue lanyard, Gray hoodie, Green stainless tumbler and USB flash drive. `catalog({q:'umbrella'})` returns only the umbrella.
  - **`item`:**
    - Ryan viewing the umbrella gets no `distinguishing_marks`, `custody` null and `reporter` null.
    - Ryan viewing his own lost "Green tumbler" gets `distinguishing_marks`.
    - Jellica viewing the motorcycle key gets no `distinguishing_marks`, `questions[0]` without an `expected_answer` key, and a non-null `custody`.
    - Kasther viewing the motorcycle key gets `questions[0].expected_answer === 'Ride safe'`.
    - Ryan viewing Loa's lost "Wireless earbuds case" is refused with `DENIED`.
  - **`fileReport`:**
    - A lost report by Jellica is refused with `DENIED`.
    - A found report by Ryan with no question throws `Add at least one verification question for a found item.`
    - A valid lost "Green tumbler" (Tumblers and bottles, Belmonte) by Loa is stored with status `open`, and adds a `match_suggestion` row linking it to the Green stainless tumbler, plus a notification to Loa.
  - **`fileClaim`:**
    - Kasther is refused with `DENIED`.
    - Ryan claiming the umbrella with a 40-character statement and the answer `K.M.` stores a claim answer with `is_correct = 1`, sets the item to `claim_pending`, and notifies Ryan and every user who can `reviewClaims`.
    - A second claim by Ryan on the same item throws `You already have a claim in review for this item.`
  - **Cross-user reads:** as Ryan, `myActivity(2)`, `notifications(2)` and `unreadCount(2)` are each refused with `DENIED`.
  - **Uploads:** `save_upload('data:image/jpeg;base64,' . base64_encode('<?php echo 1;'), 'items', ['image/jpeg','image/png','image/webp'])` throws the upload message, and no file is written.
- [ ] **Step 2: Run `npm test` and confirm the "student" group fails.**
- [ ] **Step 3: Implement.** Port `generate_matches` from today's `spGenerateMatches`, with the same scoring.
- [ ] **Step 4: Run `npm test`, and confirm everything passes.**
- [ ] **Step 5: Commit.**

---

### Task 4: Office actions and file serving

**Files:**
- Create:
  - `api/lib/custody.php`: `consoleCounts`, `turnoverQueue`, `registry`, `itemForReceive`, `receiveItem`, `disposalQueue`, `approveDisposal`, `hotspots`
  - `api/lib/review.php`: `pendingClaims`, `reviewClaim`, `releaseQueue`, `claimForRelease`, `releaseItem`, `matches`, `setMatch`
  - `api/lib/admin.php`: `auditLog`, `syncLog`
  - `api/file.php`, with the helper `file_allowed(PDO $db, ?array $actor, string $kind, int $id): ?array`
- Modify: `api/index.php` and `tests/run.php`.

**Interfaces:**
- Consumes: Tasks 2 and 3.
- Produces:
  - Every action has the same name, inputs, JSON shape and messages as today's JS.
  - `itemForReceive({reportId})` returns `report_view`, and requires `officeWork`.
  - `claimForRelease({claimId})` returns `{claim, claimant:{first_name,last_name,school_id_no}, item}`, and requires `officeWork`.
  - `releaseItem` stores the signature through `save_upload(..., 'signatures', ['image/png'])`, keeping its path in `digital_signature`. Claim proofs from Task 3 go to `uploads/proofs/`.
  - `api/file.php?kind=item|proof|signature&id=<row id>` uses `file_allowed`:
    - item photos: any signed-in user
    - proofs: the claimant, or anyone who can `reviewClaims`
    - signatures: anyone who can `officeWork`

    It streams the file with its MIME type and `X-Content-Type-Options: nosniff`. Anyone else gets 404.

- [ ] **Step 1: Write the failing tests**, test group "office":
  - **`receiveItem`:** as Jellica on the QCU ID, it sets the status to `in_custody` and stores custody with `storage_location` `'storage locker, New Academic Building'` and a retention deadline 180 days ahead (IDs and cards). Receiving it again throws `This item was already received.`
  - **`reviewClaim`:**
    - Kasther approving the flash drive claim sets the item to `awaiting_release`.
    - Reviewing it again throws `This claim was already reviewed.`
    - A claim inserted with Kasther as the claimant, then reviewed by Kasther, throws `You can't review your own claim.`
  - **`releaseItem`:**
    - As Jellica on Loa's approved key, with a valid 1×1 PNG signature, it stores a `retrieval_log` row, sets the claim to `released`, the item to `returned` and the custody to `released`.
    - With no signature it throws `The claimant needs to sign before release.`
  - **`approveDisposal` on the hoodie:**
    - Reese is refused with `DENIED`.
    - Kasther returns `'first'`, with status `pending_disposal`.
    - Kasther again throws `A different custodian must give the second approval.`
    - Christien returns `'final'`, with the item `disposed` and archived.
    - The calculator, which isn't overdue yet, throws its `The retention period ends on …` message.
  - **Audit and log access:** `auditLog` as Reese includes the trigger rows, whose `user_id` is the acting user. As Ryan it's refused with `DENIED`.
  - **`file_allowed`:** returns null for Ryan on a signature, and a row for Jellica.
- [ ] **Step 2: Run `npm test` and confirm the "office" group fails.**
- [ ] **Step 3: Implement.**
  - `receiveItem`, `reviewClaim`, `releaseItem` and `approveDisposal` lock their row with `SELECT … FOR UPDATE` inside the transaction.
  - If the trigger `trg_custody_bu` signals, return its message with status 400.
- [ ] **Step 4: Run `npm test`, and confirm everything passes.**
- [ ] **Step 5: Commit.**

---

### Task 5: Permission self-check and demo reset

**Files:**
- Create: `api/lib/selfcheck.php`
- Modify: `api/lib/admin.php`, `api/index.php` and `tests/run.php`.

**Interfaces:**
- Consumes: every action from Tasks 2 to 4.
- Produces:
  - `permission_cases(PDO $db): array`, a list of `['label' => string, 'run' => callable(): void]`. It holds the 46 cases in today's `runPermissionCheck` (`js/demo-data.js` on `main`), ported one for one with the same labels, the new names and the same blocked or allowed expectations.
  - `action_checkPermissions($db, $actor, $in)`:
    - requires `testing` and a signed-in actor
    - runs every case inside one transaction that is always rolled back
    - returns `['passed' => int, 'failed' => string[]]`
  - `action_resetDemo($db, $actor, $in)`:
    - requires `testing` and the Administrator role
    - resets the config's `db.name` and destroys the session
    - returns null

- [ ] **Step 1: Write the failing tests:**
  - As Ryan, `action_checkPermissions` returns `passed === 46` and `failed === []`.
  - Afterwards, row counts in `user`, `claim`, `custody_record`, `audit_log` and `notification` are unchanged.
  - `action_resetDemo` as Kasther is refused with `DENIED`.
  - With `testing` false, both actions throw `ApiError(404, 'Not found.')`.
- [ ] **Step 2: Run `npm test` and confirm it fails.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run `npm test`, and confirm everything passes.**
- [ ] **Step 5: Commit.**

---

### Task 6: Front end on the API, with a clean sign-in page

**Files:**
- Modify:
  - `js/app.js`
  - `index.html`
  - `css/style.css`, only if the form needs it
  - `.claude/launch.json`, pointing `site` at `C:/xampp/php/php.exe` with arguments `-S 127.0.0.1:8000 router.php` on port 8000
- Delete: `js/demo-data.js` and its `<script>` tag.

**Interfaces:**
- Consumes: the actions from Tasks 2 to 5.
- Produces:
  - `post(action: string, body = {}): Promise<any>` does a `fetch('api/index.php?action=' + action, {method:'POST', headers:{'Content-Type':'application/json','X-iFind':'1'}, credentials:'same-origin', body: JSON.stringify(body)})`. It returns `data` or throws `Error(error)`.
  - `api.*` keeps today's names and arguments, now calling `post`.
  - `Session` holds `{user, role, can, testing}` from `me`. `can(action)` reads `Session.can`, and the JS `CAN` table and `ROLE`-based role lists are deleted.

- [ ] **Step 1: Remove the mock database.** Delete from `js/app.js`:
  - `DB`, `SEQ`, `insert`, `update`, `find`, `where`, `transaction`, `read`, `loadData`
  - the seed functions, the `proc*` functions, `reportView`, `userMatches` and `activeClaimOn`
  - anything only they used

  Every view that read them awaits the new actions instead: `openReceive` uses `itemForReceive`, `openRelease` uses `claimForRelease`, `startClaim` uses `item`, `openItem` uses `myMatches` and `myActiveClaim`, and `read-all` uses `markAllRead`.
- [ ] **Step 2: Build the sign-in page.** `index.html` gets a form with:
  - an `Email` field (type email, `autocomplete="username"`)
  - a `Password` field (type password, `autocomplete="current-password"`)
  - a `Sign in` button

  Errors from `signIn` show in `#login-message`, which has `role="alert"`. Remove the demo-accounts block, `#demo-switch` and the "New here?" line. Boot runs `me`, then shows the app or the sign-in page. Sign out runs `signOut`, then the sign-in page.
- [ ] **Step 3: Rewire Testing tools and handle ended sessions.**
  - Render "Testing tools" only when `Session.testing`.
  - "Check permissions" calls `checkPermissions` and shows today's modal.
  - Add "Reset demo data" for Administrators, behind an in-app confirm that says `This erases every change and restores the demo accounts and items.` It calls `resetDemo` and reloads.
  - Offline intake keeps its IndexedDB buffer keyed by email, and calls `syncBuffered`.
  - A 401 from any action shows the sign-in page with `Your session ended. Sign in again.`
- [ ] **Step 4: Check it in the browser.** Run `npm run db:reset`, then `preview_start {name: "site"}`, and sign in through the form using the passwords in `config.php`:
  1. **Ryan:** sees the claim being checked and the match.
  2. **Kasther:** approves Ryan's claim, and gives disposal approval 1 for the hoodie.
  3. **Christien:** gives disposal approval 2, and the hoodie is disposed.
  4. **Loa:** the key is ready for pickup.
  5. **Jellica:** receives the QCU ID, and releases the key with a drawn signature.
  6. **Reese:** the activity log shows these actions, and Disposal has no Approve button.

  Then check:
  - A reload keeps every change.
  - A wrong password shows `Wrong email or password.`
  - At phone width, the sign-in form and the tab bars look right.
  - "Check permissions" shows 46 passed.
  - `read_console_messages {onlyErrors: true}` is empty.

  Run `npm run db:reset` afterwards.
- [ ] **Step 5: Commit.**

---

### Task 7: Docs and the defense setup

**Files:**
- Modify: `README.md` and `PRODUCT.md`.

- [ ] **Step 1: Update README.md.** It covers:
  - **Setup:** XAMPP with MySQL started, then copy `config.example.php` to `config.php` and set the passwords.
  - **Commands:** `npm run db:reset`, `npm start` (http://localhost:8000) and `npm test`.
  - **The demo accounts table:** name, email and role, with no passwords, plus "Passwords are in `config.php` (not in git)".
  - **The defense:** run `cloudflared tunnel --url http://127.0.0.1:8000` and share the https address or a QR code of it. Set `testing` to false for the clean UI, and run `npm run db:reset` beforehand.
  - **Apache fallback:** if the built-in server is too slow, serve the folder through XAMPP Apache, with `.htaccess` files (`Require all denied`) in `api/lib`, `database`, `uploads` and `tests`, plus one blocking `config.php`.
- [ ] **Step 2: Update PRODUCT.md.** The "Capabilities and Constraints" bullets now describe:
  - the PHP 8.2 and MySQL (MariaDB) backend, with the rules in PHP and triggers for audit and disposal
  - password sign-in, with sign-up still to come
  - the demo data in the database, with "Reset demo data"
- [ ] **Step 3: Check.**
  - `grep -n "demo-data.js\|resets when the page reloads\|mock database" README.md PRODUCT.md` gives no output.
  - `git grep -n -F -f <(C:/xampp/php/php.exe -r '$c = require "config.php"; echo implode("\n", array_values($c["demo_passwords"]));')` gives no output, so no current demo password is committed.
- [ ] **Step 4: Commit.**
