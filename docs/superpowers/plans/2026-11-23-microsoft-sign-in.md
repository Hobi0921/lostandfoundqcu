# Microsoft Sign-In Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the simulated email sign-in with the real Microsoft sign-in page for QCU accounts. The account name comes from the Microsoft profile, and the student ID (`25-0244`) goes in the school ID, never in the name.

**Architecture:** A new `js/microsoft.js` holds two things:
- the pure claims → account mapping, unit-tested in Node
- a thin wrapper around Microsoft's MSAL Browser library

`js/app.js` gains `api.signInMicrosoft`, `api.setMyName`, a UI seam `completeMicrosoftSignIn(claims)`, and a one-time "What's your name?" step. Demo accounts keep the existing `api.signIn(email)` path.

**Tech Stack:** Plain browser JavaScript, MSAL Browser from cdn.jsdelivr.net (exact pinned version), and Node's built-in `node:test` for unit tests.

**Spec:** `docs/superpowers/specs/2026-11-23-microsoft-sign-in-design.md`

## Global Constraints

- **Dependencies:** the only new one is the MSAL Browser script, loaded from `https://cdn.jsdelivr.net/npm/@azure/msal-browser@<exact version>/…`. Pin an exact version, never a range or `latest`. Nothing is installed with npm.
- **Secrets:** no app secret anywhere. `CONFIG.microsoft = { clientId: '', tenantId: '' }` holds the two non-secret values from the MIS Office.
- **Allowed accounts:** only `@qcu.edu.ph` accounts whose `tid` equals `CONFIG.microsoft.tenantId`. The refusal copy is exactly `Use your QCU Microsoft account.`
- **Names:** an account is never named with a bare ID. The student ID pattern is `^\d{2}-\d{4}$`.
- **Testing build:** the demo accounts and "Switch demo account" keep working with `CONFIG.microsoft` empty. `runPermissionCheck()` stays at `failed: []`, 46 passed.
- **Draft build:** without `js/demo-data.js`, the app still loads.
- **Permission error:** the text stays exactly `Your account doesn't have permission to do that.`
- **Copy:** plain, calm English (PRODUCT.md voice), with no pronouns for people.
- **Sign out:** clears iFind's session and MSAL's local cache only, never the Microsoft session.
- **Commits:** end each commit message with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **The person cancels on Microsoft's page, or Microsoft returns an error.** The sign-in page shows a plain message such as "Sign-in didn't finish. Try again." It never shows a blank screen. This is covered in Task 3, Step 4.
2. **A reload after a Microsoft sign-in.** The person is signed back in from MSAL's cache, with the same name, including a name typed in the name step. They're never asked again. This is covered in Task 3, Step 5.
3. **Sign out, then a reload.** The person stays signed out, and neither a demo session nor a Microsoft session comes back. This is covered in Task 3, Step 5.
4. **A one-word name or an ALL CAPS "LAST, FIRST M." name.** Both are mapped sensibly. This is covered by the Task 1 tests.
5. **An uppercase email, for example `25-0244@QCU.EDU.PH`.** It's lower-cased, and the student ID is still found. This is covered by the Task 1 tests.

---

### Task 1: Claims → account mapping, with unit tests

**Files:**
- Create: `js/microsoft.js` (the mapping part only in this task)
- Create: `tests/microsoft.test.js`
- Modify: `package.json`, adding `"test": "node --test"`

**Interfaces:**
- Produces, in `js/microsoft.js`. These are browser globals, and the file ends with `if (typeof module !== 'undefined') module.exports = { splitName, accountFromClaims };`.
  - `splitName(fullName: string): { firstName: string, lastName: string }`
  - `accountFromClaims(claims, { tenantId: string, domain: string, startingRoles: Record<string,string> }): { email, firstName, lastName, schoolId, roleName, needsName }`. It throws `Error('Use your QCU Microsoft account.')` for a wrong domain or a wrong `tid`.

- [ ] **Step 1: Write the failing tests** in `tests/microsoft.test.js` with `node:test` and `node:assert/strict`, using `require('../js/microsoft.js')`. Let `T = '11111111-2222-3333-4444-555555555555'` and `opts = { tenantId: T, domain: 'qcu.edu.ph', startingRoles: { 'k.segarra@qcu.edu.ph': 'Custodian', '25-9999@qcu.edu.ph': 'Security Guard' } }`.

**`splitName`**

| Input | `firstName` | `lastName` |
|---|---|---|
| `'Juan Dela Cruz'` | `'Juan'` | `'Dela Cruz'` |
| `'DELA CRUZ, JUAN M.'` | `'Juan M.'` | `'Dela Cruz'` |
| `'MARIA CLARA SANTOS'` | `'Maria Clara'` | `'Santos'` |
| `'Maria de la Paz'` | `'Maria'` | `'de la Paz'` |
| `'José Rizal Mercado'` | `'José Rizal'` | `'Mercado'` |
| `'Maria'` | `'Maria'` | `''` |
| `'  '` | `''` | `''` |

**`accountFromClaims`**

| Claims | Expected result |
|---|---|
| `{ preferred_username: '25-0244@qcu.edu.ph', name: 'Juan Dela Cruz', tid: T }` | `{ email: '25-0244@qcu.edu.ph', firstName: 'Juan', lastName: 'Dela Cruz', schoolId: '25-0244', roleName: 'Student', needsName: false }` |
| `{ preferred_username: '25-0244@QCU.EDU.PH', name: 'Ana Reyes', tid: T }` | `email` is `'25-0244@qcu.edu.ph'`, `schoolId` is `'25-0244'` |
| `{ preferred_username: '25-0244@qcu.edu.ph', name: 'X', given_name: 'Ana', family_name: 'Reyes', tid: T }` | `firstName` is `'Ana'`, `lastName` is `'Reyes'` |
| `{ preferred_username: '25-0244@qcu.edu.ph', name: '25-0244', tid: T }` | `needsName: true`, `firstName: ''`, `lastName: ''` |
| `{ preferred_username: '25-0244@qcu.edu.ph', tid: T }` (no `name`) | `needsName: true` |
| `{ preferred_username: 'j.delacruz@qcu.edu.ph', name: 'j.delacruz', tid: T }` | `needsName: true` |
| `{ preferred_username: 'j.delacruz@qcu.edu.ph', name: 'Juan Dela Cruz', tid: T }` | `roleName: 'Faculty/Staff'`, `schoolId: ''` |
| `{ preferred_username: 'k.segarra@qcu.edu.ph', name: 'Kasther Segarra', tid: T }` | `roleName: 'Custodian'` |
| `{ preferred_username: '25-9999@qcu.edu.ph', name: 'Jellica Fontanilla', tid: T }` | `roleName: 'Security Guard'`, `schoolId: '25-9999'` |
| `{ preferred_username: 'juan@gmail.com', name: 'Juan', tid: T }` | throws `/Use your QCU Microsoft account\./` |
| `{ preferred_username: '25-0244@qcu.edu.ph', name: 'Juan', tid: 'other' }` | throws `/Use your QCU Microsoft account\./` |
| `{ preferred_username: '25-0244@qcu.edu.ph.evil.com', name: 'Juan', tid: T }` | throws |

- [ ] **Step 2: Run the tests and confirm they fail**

Run: `npm test`
Expected: FAIL, because `js/microsoft.js` doesn't exist yet.

- [ ] **Step 3: Implement `splitName` and `accountFromClaims` in `js/microsoft.js`**

`splitName` follows the spec's name rules. In order:
1. A comma means "LAST, FIRST".
2. Otherwise, the first surname particle after the first word starts the last name. The particles are `de, del, dela, de la, delos, de los, san, sta, sta., santa, da, dos, van, von`, matched case-insensitively.
3. Otherwise, the last word is the last name.
4. Title-case the result only when the input has no lowercase letters.

`accountFromClaims` lower-cases and trims `preferred_username`. It requires the email to end with exactly `@` + `domain`, and requires `claims.tid === tenantId`. It takes the name from `given_name`/`family_name` when both are non-empty, and otherwise uses `splitName(claims.name)`. `needsName` is true when the derived `firstName` is empty, or when the trimmed name matches `^\d{2}-\d{4}$` or equals the email's local part. When it's true, both name fields are `''`. `roleName` is the email's entry in `startingRoles` (lookup with lower-cased keys), or `'Student'` when the local part matches `^\d{2}-\d{4}$`, or else `'Faculty/Staff'`.

- [ ] **Step 4: Run the tests and confirm they pass**

Run: `npm test`
Expected: every test passes, and the output has no warnings.

- [ ] **Step 5: Commit** `js/microsoft.js`, `tests/microsoft.test.js` and `package.json`.

---

### Task 2: Data layer for Microsoft accounts

**Files:**
- Modify: `js/app.js`:
  - `CONFIG` (top of the file)
  - the `api` object next to `signIn(email)`
  - `Session.save` and `Session.restore` only if needed

**Interfaces:**
- Consumes: `accountFromClaims` from Task 1. It's a browser global once Task 3 loads `js/microsoft.js` before `js/app.js`.
- Produces:
  - `CONFIG.microsoft = { clientId: '', tenantId: '' }`, with a comment saying to paste in the Application (client) ID and Directory (tenant) ID from the QCU MIS Office.
  - `api.signInMicrosoft(account): Promise<{ user, needsName: boolean }>`. `account` is what `accountFromClaims` returns.
  - `api.setMyName(firstName: string, lastName: string): Promise<User>`

- [ ] **Step 1: Implement `api.signInMicrosoft`**

It runs inside `transaction`, like `signIn`. It finds the user by `institutional_email`.

When there's **no user yet**, it creates one:
- `role_id` comes from `account.roleName`, falling back to Student if the role is missing.
- `school_id_no` is `account.schoolId`.
- The names are the account's names.
- The other fields are filled the same way `signIn` creates users.

When the **user exists**:
- If `!account.needsName`, update `first_name` and `last_name`.
- If `school_id_no` is empty and `account.schoolId` is set, fill it.
- Never change the role.

After either branch:
- When the resulting user has no `first_name`, read the remembered name from `localStorage` key `ifind-name:<email>` (JSON `{ firstName, lastName }`, with try/catch). Apply it if it's present.
- Refuse suspended accounts with the same message `signIn` uses.
- Return `{ user, needsName: !user.first_name }`.

Add this comment at the localStorage use: `// shortcut: the prototype's data resets on reload, so a typed name is kept in localStorage as a stand-in for the USER row; drop this when the real database exists`

- [ ] **Step 2: Implement `api.setMyName(firstName, lastName)`**

It runs inside `transaction`, and the actor must be signed in. It validates that the trimmed `firstName` is at least 1 character and at most 60, and `lastName` at most 60. Errors:
- `Enter your first name.`
- `Keep each name under 60 characters.`

It refuses names matching `^\d{2}-\d{4}$` with `Enter your name, not your student number.`

It then updates the actor's row, writes `ifind-name:<email>` to localStorage (with try/catch), and returns the user.

- [ ] **Step 3: Check it in the browser**

Run `preview_start {name: "site"}`. Sign in as any demo account, then run:

```js
const r = await api.signInMicrosoft({ email: '25-0244@qcu.edu.ph', firstName: '', lastName: '', schoolId: '25-0244', roleName: 'Student', needsName: true });
Session.user = r.user;
const u = await api.setMyName('Juan', 'Dela Cruz');
const again = await api.signInMicrosoft({ email: '25-0244@qcu.edu.ph', firstName: '', lastName: '', schoolId: '25-0244', roleName: 'Student', needsName: true });
[r.needsName, u.first_name, again.needsName, again.user.first_name, again.user.school_id_no]
```

Expected: `[true, 'Juan', false, 'Juan', '25-0244']`.

Then run `await api.setMyName('25-0244', '')`. Expected: it rejects with `Enter your name, not your student number.`

Then run `await runPermissionCheck()`. Expected: `failed: []`.

- [ ] **Step 4: Commit** `js/app.js`.

---

### Task 3: Microsoft sign-in page, name step, restore and sign out

**Files:**
- Modify: `index.html`:
  - the `#login-form` block
  - the script tags in `<head>`: MSAL, then `js/microsoft.js`, then `js/app.js`, all `defer`, in that order, with `js/demo-data.js` staying last
- Modify: `js/microsoft.js`, adding the `MicrosoftAuth` wrapper
- Modify: `js/app.js`:
  - `showLogin`, `signIn`, `signOut`, `boot`
  - the login-form wiring in `bindGlobalEvents`
  - a new `microsoft-sign-in` action
  - `completeMicrosoftSignIn`
- Modify: `css/style.css`, only if the name step needs layout

**Interfaces:**
- Consumes: `api.signInMicrosoft`, `api.setMyName` and `CONFIG.microsoft` from Task 2, and `accountFromClaims` from Task 1.
- Produces:
  - `MicrosoftAuth.status(): 'unconfigured' | 'unavailable' | 'ready'`. It's `unconfigured` when `clientId` or `tenantId` is empty, and `unavailable` when `typeof msal === 'undefined'`.
  - `MicrosoftAuth.init(config): Promise<{ claims: object|null, error: string|null }>`. It creates `new msal.PublicClientApplication(...)` with:
    - `auth: { clientId, authority: 'https://login.microsoftonline.com/' + tenantId, redirectUri: location.origin, postLogoutRedirectUri: location.origin }`
    - `cache: { cacheLocation: 'sessionStorage' }`

    It awaits `initialize()` and `handleRedirectPromise()`. It returns the redirect result's `account.idTokenClaims`, or else the first cached account's claims. If Microsoft returned an error, it returns `error` instead.
  - `MicrosoftAuth.signIn(): Promise<void>`, which calls `loginRedirect({ scopes: ['openid', 'profile', 'email'], prompt: 'select_account' })`
  - `MicrosoftAuth.signOut(): Promise<void>`, which clears MSAL's local cache only: `logoutRedirect({ onRedirectNavigate: () => false })`
  - `completeMicrosoftSignIn(claims): Promise<void>` in `js/app.js`. It calls `accountFromClaims` with `{ ...CONFIG.microsoft, domain: CONFIG.allowedDomain, startingRoles: CONFIG.startingRoles }`, then `api.signInMicrosoft`, then either renders the app or shows the name step. A thrown error shows on the sign-in page.

- [ ] **Step 1: Pin the MSAL version**

Choose an exact, established MSAL Browser 3.x release whose UMD bundle exposes the global `msal`. Run `curl -sI https://cdn.jsdelivr.net/npm/@azure/msal-browser@<version>/lib/msal-browser.min.js`. Expected: `HTTP/… 200`. Record the version in the commit message.

- [ ] **Step 2: Build the sign-in page**

- Remove the email field and its `wireValidation` wiring.
- Keep the existing Microsoft button, now `type="button" data-action="microsoft-sign-in"`.
- Add `<p id="login-message" class="login__note" role="status">`.

The page by state:
- **`unconfigured`:** the button is disabled, and the message reads `Microsoft sign-in isn't set up yet. Use a demo account below.`
- **`unavailable`:** the button is disabled, and the message reads `Microsoft sign-in couldn't load. Check the connection and reload.`
- **Clicked while `isOffline()`:** the message reads `You're offline. Connect to sign in with Microsoft.`

Demo-account sign-in (`signIn(email, btn)`) shows its errors in `#login-message` instead of on the removed email field. The `login__note` "New here?…" line stays.

- [ ] **Step 3: Add the name step**

When `needsName` is true, the sign-in panel shows a small form with:
- the heading `What's your name?`
- the hint `We use it on your claims and at pickup.`
- `First name` and `Last name` fields
- a `Continue` button

It uses the existing `.field` markup and `wireValidation`. Submitting calls `api.setMyName`. Errors go on the field, using the messages from Task 2. On success, render the app.

- [ ] **Step 4: Wire boot, restore and errors**

`boot` becomes async: `loadData` → `Session.restore` → `bindGlobalEvents` → `IntakeBuffer.open`.

Then:
- If there's no `Session.user` and `MicrosoftAuth.status() === 'ready'`, await `MicrosoftAuth.init(CONFIG.microsoft)`.
  - If it returns `claims`, run `completeMicrosoftSignIn(claims)`.
  - If it returns `error`, `showLogin()` with the message `Sign-in didn't finish. Try again.`
- Otherwise, `render()`.

- [ ] **Step 5: Wire sign out and check everything in the browser**

`signOut` also awaits `MicrosoftAuth.signOut()` when the status is `ready`. Wrap it in try/catch, so a library failure never blocks signing out of iFind.

Browser checks (`preview_start {name: "site"}`, reloading with `?v=N`):

1. **Empty `CONFIG.microsoft`:** the button is disabled and shows the "isn't set up yet" message. Ryan's demo card signs in. Sign out, then reload: the sign-in page shows. `runPermissionCheck()` returns `failed: []`.
2. **Name step, using the seam with a test tenant:** in the console, set `CONFIG.microsoft.tenantId = 'T'` and sign out. Then run `await completeMicrosoftSignIn({ preferred_username: '25-0244@qcu.edu.ph', name: '25-0244', tid: 'T' })`.
   - Expected: the name step shows.
   - Typing `25-0244` as the first name shows the student-number error on the field.
   - Typing `Juan` and `Dela Cruz` opens the app, and the sidebar chip shows `Juan Dela Cruz` with `Student`.
   - `Session.user.school_id_no === '25-0244'`.
3. **Seam with a full name:** `completeMicrosoftSignIn({ preferred_username: '25-0245@qcu.edu.ph', name: 'DELA CRUZ, MARIA', tid: 'T' })` goes straight to the app as `Maria Dela Cruz`.
4. **Wrong domain:** `completeMicrosoftSignIn({ preferred_username: 'a@gmail.com', name: 'A', tid: 'T' })` shows `Use your QCU Microsoft account.` on the sign-in page.
5. **Fake but well-formed config** (`clientId` and `tenantId` set to any GUIDs in the console, then call `MicrosoftAuth.init(CONFIG.microsoft)`): clicking the button navigates to `login.microsoftonline.com`. Check the URL with `tabs_context`. Microsoft showing "application not found" is expected without the real values. Navigate back afterwards.
6. `read_console_messages {onlyErrors: true}` is empty, apart from the expected Microsoft error page in check 5.

- [ ] **Step 6: Commit** `index.html`, `js/microsoft.js`, `js/app.js` and any CSS.

---

### Task 4: Docs

**Files:**
- Modify: `README.md`, `PRODUCT.md`

- [ ] **Step 1: Update README.md**

Add a "Microsoft sign-in" section:
- paste the MIS Office's Application (client) ID and Directory (tenant) ID into `CONFIG.microsoft` in `js/app.js`
- the redirect URI MIS must register is `http://localhost:8000`
- set staff roles with `CONFIG.startingRoles`
- run `npm test` for the sign-in unit tests

Keep the demo accounts section.

- [ ] **Step 2: Update PRODUCT.md**

The Authentication bullet now says: Microsoft Entra ID sign-in uses MSAL once the MIS Office registers the app, the name comes from the Microsoft profile, and the student ID becomes the school ID. Token checks on a server are still planned. Roles still come from the USER table, with the `startingRoles` override.

- [ ] **Step 3: Check and commit**

Run: `grep -n "simulated" README.md PRODUCT.md`
Expected: no line still says Microsoft sign-in is simulated.

Commit both files.
