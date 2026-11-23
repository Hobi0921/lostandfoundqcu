# Roles, Navigation and Storage Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give each iFind QCU role exactly its job, enforced in the data layer. Give each role its own menu and phone tab bar, add a guided demo with the new account names, and replace storage bins with the single New Academic Building storage locker.

**Architecture:** A single `CAN` permission table in `js/app.js` is the only source of role rules. `api.*` methods, routes, menus, buttons and private-detail visibility all read from it. Demo-only code stays in `js/demo-data.js`, so the draft build loses it automatically: the walkthrough guide, the account switcher's data and the permission self-check.

**Tech Stack:** Plain HTML, CSS and JavaScript. No framework, no build step. The dev server is `jwebserver` on port 8000, from `.claude/launch.json` config `site`.

**Spec:** `docs/superpowers/specs/2026-11-23-roles-navigation-storage-design.md`

## Global Constraints

- No framework, build step or new dependency. Plain browser JavaScript in the existing files.
- Role names are exactly: `Student`, `Faculty/Staff`, `Custodian`, `Security Guard`, `Administrator` (the `ROLE` constant).
- Status words stay exactly as in PRODUCT.md. Item: "Still looking", "Awaiting turnover", "In custody", "Claim in review", "Ready for pickup", "Returned", "Disposed". Claim: "Being checked", "Ready for pickup", "Not approved", "Picked up".
- The permission error text stays exactly: `Your account doesn't have permission to do that.`
- Storage place text, everywhere it's stored or shown: `storage locker, New Academic Building`.
- Student-facing pickup lines name `the guard on duty at the New Academic Building` and the school ID. Hours text: `Any time a guard is on duty in the New Academic Building`.
- Never show a placeholder such as `[review time]` to students. If a `CONFIG.office` fact is empty, leave out its sentence.
- Demo-only code goes in `js/demo-data.js` and must be optional: `js/app.js` checks `typeof X !== 'undefined'` before using it.
- Switching demo accounts must never reload the page, because the data resets on reload.
- Use they/them or no pronoun for demo people in any copy.
- Interface copy is plain, calm English (PRODUCT.md voice).
- The folder is not a git repository, so there are no commit steps. If the team runs `git init` first, commit after each task.

## Review Focus

These are the places the spec implies but no test exercises, where a real user is most likely to be hurt.

1. **A route opened by URL that the role can't see.** For example, a guard types `#/claims`. Expected: the toast "Your account can't open that page." and a redirect to Home, never a blank page or a data error. This is covered in Task 3, Step 6.
2. **Switching accounts while a modal or the phone menu is open.** Expected: the modal and the menu close, and the new account lands on its own Home with its own tab bar. This is covered in Task 5, Step 5.
3. **An office account submits a found item while "Pretend I'm offline" is on.** Expected: it lands on Home and sees "Not sent yet" with "Send now". After going back online, "Send now" files the report. This is covered in Task 3, Step 7.
4. **The administrator opens Disposal.** Expected: the "Ready to dispose" list shows, but with no Approve button, and the header says custodians approve. Calling the API directly still refuses. This is covered by the Task 1 check and Task 4, Step 5.
5. **"Check permissions" pressed while offline.** Expected: the check doesn't run and says it needs the connection, instead of reporting false failures. This is covered in Task 1, Step 1.

---

### Task 1: Permission table, data-layer checks and the "Check permissions" self-check

**Files:**
- Modify: `js/app.js`:
  - `ROLE`, `CONSOLE_ROLES` and `REVIEW_ROLES` (lines 267-271)
  - `requireRole` (line 352)
  - the `api` object (lines 509-826)
  - `Session.isConsole` (line 921)
- Modify: `js/demo-data.js`, appending the self-check
- Modify: `index.html`, the `.dev-tools` block (Testing tools)

**Interfaces:**
- Produces:
  - `CAN: Record<string, string[]>`. Keys and roles:
    - `reportLost`: [Student, Faculty/Staff]
    - `logFound`: all five roles
    - `claim`: [Student, Faculty/Staff]
    - `myItems`: [Student, Faculty/Staff]
    - `officeWork`: [Custodian, Security Guard, Administrator]
    - `seePrivate`: [Custodian, Administrator]
    - `reviewClaims`: [Custodian, Administrator]
    - `reviewMatches`: [Custodian, Administrator]
    - `viewDisposal`: [Custodian, Administrator]
    - `approveDisposal`: [Custodian]
    - `auditLog`: [Administrator]
  - `can(action: string, roleName = Session.role): boolean`
  - `roleOf(userId: number): string | null`
  - `requireCan(actorId: number, action: string): User`. It throws the permission error.
  - `Session.isConsole`, which becomes `can('officeWork')`. Keep the name, because 10+ call sites use it.
  - `runPermissionCheck(): Promise<{ passed: number, failed: string[] }>`, in `js/demo-data.js`
- Removes: `CONSOLE_ROLES`, `REVIEW_ROLES` and `requireRole`. Replace every call site, including `officeTiles` (line 1404) and the `open-notif` action (line 2521). Task 3 rewrites those two properly. In this task, just swap them to `can(...)`.

- [ ] **Step 1: Write the self-check in `js/demo-data.js`**

`runPermissionCheck()` keeps the current `Session.user`. If `isOffline()` is true, it returns `{ passed: 0, failed: ['Go online first: the check needs the connection.'] }`. Otherwise, for each case it sets `Session.user = find('user', id)`, awaits the call, and records a pass or a fail. A blocked case passes only if it rejects with exactly the permission error. An allowed case passes if it resolves and its assertion holds. Restore `Session.user` in `finally`. Look up records by name, not by hard-coded ID. For example, the hoodie's custody record is the one whose report is named `'Gray hoodie'`. Let `lostPayload` be a valid lost report (Bags, Open Grounds, today, item name "Test bag"), and `claimInput = { answers: {}, statement: 'x'.repeat(40), proofs: [] }`.

Blocked cases, which must reject with the permission error:

| Account (user ID) | Calls |
|---|---|
| Ryan, Student (1) | `turnoverQueue()`, `registry()`, `pendingClaims()`, `releaseQueue()`, `matches()`, `disposalQueue()`, `hotspots()`, `consoleCounts()`, `syncLog()`, `auditLog()`, `receiveItem(<QCU ID report>)`, `reviewClaim(<flash drive claim>, 'rejected', 'check')`, `releaseItem(<motorcycle key claim>, {})`, `setMatch(<tumbler match>, 'dismissed')`, `approveDisposal(<hoodie custody>)` |
| Jellica, Guard (5) | `pendingClaims()`, `matches()`, `disposalQueue()`, `reviewClaim(<flash drive claim>, 'rejected', 'check')`, `setMatch(<tumbler match>, 'dismissed')`, `approveDisposal(<hoodie custody>)`, `auditLog()`, `fileClaim(<umbrella report>, claimInput)`, `fileReport(lostPayload)` |
| Kasther, Custodian (3) | `auditLog()`, `fileClaim(<umbrella report>, claimInput)`, `fileReport(lostPayload)` |
| Reese, Admin (6) | `approveDisposal(<hoodie custody>)`, `fileClaim(<umbrella report>, claimInput)`, `fileReport(lostPayload)` |

Allowed cases, which must resolve with the assertion true:

| Account | Call | Assertion |
|---|---|---|
| Ryan | `item(<umbrella>)` | `distinguishing_marks === undefined && custody === null && reporter === null` |
| Ryan | `item(<Ryan's lost Green tumbler>)` | `distinguishing_marks !== undefined` |
| Jellica | `item(<motorcycle key>)` | `distinguishing_marks === undefined && questions[0].expected_answer === undefined && custody !== null && reporter !== null` |
| Jellica | `registry()`, `turnoverQueue()`, `releaseQueue()`, `hotspots()` | resolves |
| Kasther | `item(<motorcycle key>)` | `questions[0].expected_answer === 'Ride safe'` |
| Kasther | `pendingClaims()` | resolves |
| Reese | `auditLog()`, `disposalQueue()` | resolves |

Label each result `"<first name> (<role>): <call>"`.

Add a "Check permissions" button to Testing tools in `index.html`. Its `data-action` is `check-permissions`, and `js/app.js` hides it when `typeof runPermissionCheck === 'undefined'`. The action calls `runPermissionCheck()` and shows the result in `openModal`. The heading is `${passed} passed` and lists each failure, or says "Every role is limited to its job." when nothing failed.

- [ ] **Step 2: Run it and confirm it fails**

Run `preview_start {name: "site"}`, sign in as any demo account, then run `await runPermissionCheck()` with `javascript_tool`.
Expected: `failed` is not empty. It includes at least `Ryan (Student): pendingClaims()` and `Reese (Administrator): approveDisposal(...)`.

Task 5 renames the demo users. Until then, the case labels are built from whatever first names are in `DB.user`, so this step works before the rename.

- [ ] **Step 3: Implement `CAN`, `can`, `roleOf` and `requireCan`, and put a check at the top of each `api` method**

Each check runs first, before any other validation, so a blocked call always gets the permission error:

| `api` method | Action checked |
|---|---|
| `turnoverQueue`, `registry`, `releaseQueue`, `hotspots`, `consoleCounts`, `receiveItem`, `releaseItem` | `officeWork` |
| `pendingClaims`, `reviewClaim` | `reviewClaims` |
| `matches`, `setMatch` | `reviewMatches` |
| `disposalQueue` | `viewDisposal` |
| `approveDisposal` | `approveDisposal` |
| `auditLog`, `syncLog` | `auditLog` |
| `fileClaim` | `claim` |
| `fileReport` and `syncBuffered`, when `report_type === 'lost'` | `reportLost` |
| `fileReport` and `syncBuffered`, otherwise | `logFound` |

The `read()` methods use `Session.user?.user_id`, as `auditLog` does today. Also add two checks:
- In `reviewClaim`: `if (claim.claimant_id === actor) throw new Error("You can't review your own claim.")`
- In `releaseItem`: `if (claim.claimant_id === actor) throw new Error("You can't release an item to yourself.")`

`setMatch` also rejects any status other than `'confirmed'` or `'dismissed'`, with `Choose same item or not a match.`

- [ ] **Step 4: Run the check again**

Run: `await runPermissionCheck()`
Expected: the only failures left are the three Jellica, Ryan and Kasther `item(...)` visibility cases, because Task 2 handles visibility. Every blocked case passes.

---

### Task 2: Private details follow the viewer's role, not a flag

**Files:**
- Modify: `js/app.js`:
  - `reportView` (line 378) and every caller that passes `true` or `forStaff`
  - `api.item` (line 552)
  - `openItem` (line 2214)
  - `openReceive` (line 2310)
  - `openRelease` (line 2393)
  - the `open-item` and `open-notif` actions

**Interfaces:**
- Consumes: `can`, `roleOf` from Task 1.
- Produces:
  - `reportView(r, viewerId = Session.user?.user_id)`:
    - `custody` and `reporter` are filled only when the viewer can `officeWork`.
    - `distinguishing_marks` and `expected_answer` are kept only when the viewer can `seePrivate`, or `r.reporter_id === viewerId` and the viewer can `myItems`.
  - `api.item(id)`: the second parameter goes away.
  - `openItem(id)`: the second parameter goes away. Drop the `data-staff="1"` attributes too, since nothing reads them now.

- [ ] **Step 1: Implement the signature change and update every caller**

Callers that passed `true` now pass nothing. `api.*` methods inside `transaction` pass `actor`.

In `openItem`:
- The "only you and the office can see this" note shows when `!can('seePrivate')`.
- The claim button needs `can('claim')` in `claimable`, alongside the existing `!isFinder` rule.

In `openReceive`, the "Hidden details" box renders only if `can('seePrivate')`.

- [ ] **Step 2: Run the check**

Run: `await runPermissionCheck()`
Expected: `failed` is `[]`.

- [ ] **Step 3: Check it in the browser**

Sign in as the guard. Open the motorcycle key from Pickups → Release, and from Browse.
Expected: no "Hidden details" box, no answers in brackets, a "Storage" row, and a "Reported by" row.
Sign in as a student and open the umbrella.
Expected: a "This is mine" button, and no "Hidden details".
Sign in as a custodian and open the umbrella.
Expected: "Hidden details" with `(KM)`, and no "This is mine" button.

---

### Task 3: Menus, tab bar and routes per role

**Files:**
- Modify: `js/app.js`:
  - `ROUTES` and `canSee` (lines 931-947)
  - `renderNav` (line 955)
  - `officeTiles` and `viewHome` (lines 1404-1459)
  - `viewReport` and the `mounts.report` submit handler (lines 1573-1747)
  - `viewMine`, to extract the queued panel (line 1768)
  - the `open-notif` action
- Modify: `css/style.css`, only if the "More" tab needs a style. It's a `<button>` inside `.tabbar`, so match `.tabbar a`.

**Interfaces:**
- Consumes: `can` from Task 1.
- Produces:
  - Each route has `need?: string` (a `CAN` key) in place of `roles`, and `canSee(route) = !route.need || can(route.need)`.
  - `pendingPanel(queued: QueuedReport[]): string`, the "Not sent yet" panel moved out of `viewMine` unchanged.
  - `OFFICE_TABS = { 'Security Guard': ['home', 'report', 'registry', 'release'], default: ['home', 'registry', 'claims', 'release'] }`

- [ ] **Step 1: Set each route's `need` and labels**

| Route | `need` | Labels |
|---|---|---|
| `mine` | `myItems` | |
| `registry`, `release`, `hotspots` | `officeWork` | |
| `claims` | `reviewClaims` | |
| `matches` | `reviewMatches` | |
| `disposal` | `viewDisposal` | |
| `audit` | `auditLog` | |
| `home`, `catalog`, `report`, `inbox` | none | |
| `catalog` | | title `Browse found items`, label `Browse found items`, `tabLabel: 'Browse'` |
| `report` | | add `officeTitle: 'Log a found item'`, `officeLabel: 'Log found item'`, `officeTabLabel: 'Log found'` |

When `!can('reportLost')`, the topbar title, sidebar and tab bar use the `office*` text for `report`.

- [ ] **Step 2: Build the tab bar per role in `renderNav`**

- When `!Session.isConsole`, the tab bar keeps today's main routes, using `tabLabel ?? label ?? title`.
- For office accounts, it uses `OFFICE_TABS[Session.role] ?? OFFICE_TABS.default`, filtered by `canSee`, plus a final `<button type="button" data-action="open-menu" aria-controls="sidebar">` showing the existing `menu` icon. If there's no `menu` icon, use the topbar's three-line path, labelled `More`.
- The sidebar shows the main routes for everyone, minus those that fail `canSee`, then the "Office" group, as today.

- [ ] **Step 3: Make the report flow and office Home role-aware**

In `viewReport`:
- When `!can('reportLost')`, treat `params.type` as `'found'`.
- Never render the chooser.
- Hide the "Change" link.

After a successful submit, or after saving offline, go to `can('myItems') ? 'mine' : 'home'`.

On office Home, put `pendingPanel(...)` at the top, using the same `IntakeBuffer.all()` filter that `viewMine` uses. `officeTiles` filters each tile by a `CAN` key:

| Tile | Key |
|---|---|
| `registry`, `release` | `officeWork` |
| `claims` | `reviewClaims` |
| `matches` | `reviewMatches` |
| `disposal` | `viewDisposal` |

- [ ] **Step 4: Route claim notifications by role**

In `open-notif`, a claim notification goes to:
- `claims`, when `can('reviewClaims')` and the claim is `pending`
- otherwise `mine?tab=claims`, when `can('myItems')`
- otherwise `release`

- [ ] **Step 5: Check the menus at desktop width**

Sign in as each role and run `[...document.querySelectorAll('#nav .nav__link span:first-of-type')].map(e => e.textContent)` with `javascript_tool`.

| Role | Expected |
|---|---|
| Student | `["Home","Browse found items","Report","My items","Inbox"]` |
| Guard | `["Home","Browse found items","Log found item","Inbox","Storage","Pickups","Stats"]` |
| Custodian | the guard's list with `"Claims","Matches","Disposal"` inserted after `"Storage"`, in `ROUTES` order: `[…,"Inbox","Storage","Claims","Pickups","Matches","Disposal","Stats"]` |
| Admin | the custodian's list plus `"Activity log"` |

- [ ] **Step 6: Check the tab bar at phone width, and a blocked URL**

Run `resize_window {preset: "mobile"}` and reload.
- Guard: the tab bar reads Home · Log found · Storage · Pickups · More, and More opens the sidebar.
- Custodian: Home · Storage · Claims · Pickups · More.
- Student: Home · Browse · Report · My items · Inbox.

As the guard, go to `#/claims`.
Expected: the toast "Your account can't open that page." and Home.
Run `resize_window {preset: "desktop"}` afterwards.

- [ ] **Step 7: Check offline intake for an office account**

As the guard, tick "Pretend I'm offline", then submit a found item.
Expected: Home shows "Not sent yet" with the item.
Untick it, then press "Send now".
Expected: the panel clears, and the item appears under Storage → To receive.

---

### Task 4: One storage locker, and pickup through the guard

**Files:**
- Modify: `js/app.js`:
  - `CONFIG.office` (lines 37-42)
  - `api.receiveItem` (line 651)
  - `officeFact` and `pickupSteps` (lines 1148-1170)
  - `STATUS_WHERE` (line 1351)
  - the Home caption (line 1437)
  - the report toast (line 1745)
  - the `viewMine` approved note (line 1791)
  - `viewRegistry` (line 1825)
  - `viewRelease` (line 1920)
  - `viewDisposal` (line 1971)
  - `openItem` hints and Storage row (lines 2233, 2235, 2241, 2256)
  - `openReceive` (line 2310)
  - `openRelease` header (line 2398)
  - the approval notification in `reviewClaim` (line 699)
- Modify: `js/demo-data.js`:
  - the `custody` helper and its calls (lines 37-73)
  - the approval notification (line 112)

**Interfaces:**
- Consumes: `can` from Task 1.
- Produces:
  - `CONFIG.office = { storage: 'storage locker, New Academic Building', pickup: 'the guard on duty at the New Academic Building', hours: 'Any time a guard is on duty in the New Academic Building', reviewTime: '' }`. `name` and `place` are removed, so grep for and replace `CONFIG.office.name` and `'place'`.
  - The `custody_record.storage_location` field replaces `storage_code`. No `storage_code` reference may remain: `grep -n storage_code js/` should return nothing.
  - `api.receiveItem(reportId)`: one parameter.

- [ ] **Step 1: Rename the field and simplify receiving**

In `receiveItem`:
- Drop the bin regex, the "Bin … is already holding an item" check and the `storageCode` parameter.
- Write `storage_location: CONFIG.office.storage`.

In `demo-data.js`, the `custody` helper drops its `storage_code` argument and writes the same value. Remove the bin strings from all seven calls.

In `openReceive`:
- No input field.
- The submit button reads `Receive into storage`.
- The success toast reads `Received into storage.`

- [ ] **Step 2: Update every place that shows storage**

- Item window: `Storage` row reads `${storage_location}, until ${date}`.
- Release window subtitle: `storage_location`.
- Pickups "Waiting" rows: `For <name>`, with no bin.
- Storage and Disposal tables: drop the Bin column.

In Storage → In storage, a row whose `daysUntil(retention_deadline) < 0` shows `<span class="badge badge--amber">Overdue</span>` in its Keep until cell. Amber means "waiting on someone" in `statusBadge`, and red is kept for final no's.

- [ ] **Step 3: Stop admins from approving disposal**

In `viewDisposal`, render the Approvals and Approve columns only when `can('approveDisposal')`. For everyone else, the header note reads `Two different custodians must approve.`

- [ ] **Step 4: Update the pickup and location copy**

`officeFact(key)` returns the escaped value, or `''` when it's empty. Callers leave out the whole sentence when it's `''`.

`STATUS_WHERE`:
- `pending_surrender`: `Not in storage yet`
- `in_custody` and `claim_pending`: `In the storage locker, New Academic Building`
- `awaiting_release`: `In the storage locker, New Academic Building, ready to pick up`

Other copy:
- Home caption: `Kept in the storage locker at the New Academic Building.`
- `openItem` line 2241: `Not in storage yet. Check back soon.`

Lines that must name `CONFIG.office.pickup` and the school ID, with wording left to the builder, keeping the PRODUCT.md voice:
- pickup steps, step 3, which also shows `CONFIG.office.hours`
- `openItem` approved hint
- the `viewMine` approved note
- the `reviewClaim` approval notification and its seeded copy in `demo-data.js`
- the found-report toast: hand the item to the guard on duty at the New Academic Building

Pickup step 2 and the `openItem` pending hint drop their "Usually within…" clause while `reviewTime` is empty.

- [ ] **Step 5: Check it**

Run: `grep -rn "storage_code\|Lost and Found office\|\[office\|\[review" js/`
Expected: no output.

In the browser:
- As the guard, receive the QCU ID. Expected: no input field, the toast `Received into storage.`, and the item in Storage → In storage with no Bin column.
- The Gray hoodie row shows `Overdue`.
- As the admin, open Disposal. Expected: no Approve button.
- As a student, Home → How pickup works shows no bracketed placeholder and names the guard on duty at the New Academic Building.

Run: `await runPermissionCheck()`
Expected: `failed` is `[]`.

---

### Task 5: Demo accounts: new names, the walkthrough guide and the account switcher

**Files:**
- Modify: `js/demo-data.js`:
  - the header comment (lines 6-12)
  - the users (lines 25-30)
  - `retrieval_log.claimant_full_name` (line 102)
  - a new `DEMO_GUIDE`
- Modify: `js/app.js`:
  - `showLogin` (line 1021)
  - `showApp` (line 1034)
  - the `demo-login` action (line 2486)
  - the login email example (line 2599)
- Modify: `index.html`, adding an empty `<div id="demo-switch"></div>` in `.sidebar__foot`, above the user chip

**Interfaces:**
- Produces: `DEMO_GUIDE: Array<[email: string, tip: string]>`, in walkthrough order.

- [ ] **Step 1: Rename the users and fill in `DEMO_GUIDE`**

| ID | First name | Last name | Email |
|---|---|---|---|
| 1 | Ryan | Laxamana | `ryan.laxamana@qcu.edu.ph` |
| 2 | Loa | Candaza | `loa.candaza@qcu.edu.ph` |
| 3 | Kasther Troi | Segarra | `kasther.segarra@qcu.edu.ph` |
| 4 | Christien | Jimenez | `christien.jimenez@qcu.edu.ph` |
| 5 | Jellica | Fontanilla | `jellica.fontanilla@qcu.edu.ph` |
| 6 | Reese | Labuni | `reese.labuni@qcu.edu.ph` |

The wallet's `claimant_full_name` becomes `Ryan Laxamana`.

`DEMO_GUIDE`, in this order, with this copy:

| Account | Tip |
|---|---|
| Ryan | `Has a flash drive claim being checked and a possible match for a lost green tumbler.` |
| Kasther | `Review Ryan's flash drive claim. Give the first disposal approval for the gray hoodie.` |
| Christien | `Give the second disposal approval. It needs a different custodian.` |
| Loa | `A motorcycle key claim is ready for pickup.` |
| Jellica | `Receive the QCU ID turnover. Release Loa's motorcycle key.` |
| Reese | `See every action in the activity log.` |

The login validation example becomes `yourname@qcu.edu.ph`.

- [ ] **Step 2: Number the sign-in demo cards and show each tip**

When `DEMO_GUIDE` is defined, `showLogin` renders the accounts in its order. Each card shows the step number, the name, the role badge and the tip. The cards stay `data-action="demo-login"` buttons. Without `DEMO_GUIDE`, keep today's rendering.

- [ ] **Step 3: Add "Switch demo account"**

When `DEMO_GUIDE` is defined, `showApp` fills `#demo-switch` with a `btn btn--ghost-light btn--block` button. Its `data-action` is `switch-account` and its label is `Switch demo account`.

That action:
- closes the menu
- opens `openModal` with the same numbered cards
- marks the current account with `aria-current="true"`

The `demo-login` action calls `closeModal()` before `signIn(...)` when the modal is open. `signIn` already re-renders in place and never reloads.

- [ ] **Step 4: Check the sign-in page**

Sign out. Expected: six numbered cards in the order Ryan, Kasther Troi, Christien, Loa, Jellica, Reese, each with a tip, and no old names anywhere.
Run: `grep -rn "Juan\|Ana Reyes\|Ramon\|Liza\|Jose Bautista\|Carla" js/ index.html README.md`
Expected: no output.

- [ ] **Step 5: Walk the full demo with the switcher, without reloading**

1. As Kasther, approve Ryan's claim.
2. Approve disposal of the gray hoodie. Expected toast: `Approved. Waiting for a second approver.`
3. Open the phone menu, then use "Switch demo account" to pick Christien. Expected: the modal and menu close, and Christien's Home loads.
4. Approve the hoodie again. Expected toast: `Item disposed.`
5. Switch to Loa. Expected: the key shows "Ready for pickup".
6. Switch to Jellica and release the key.
7. Switch to Reese. Expected: the activity log lists the approvals and the release.

---

### Task 6: Naming fixes and tappable Inbox rows

**Files:**
- Modify: `js/app.js`:
  - the match notifications (lines 503 and 769)
  - `viewInbox` (line 1816)
- Modify: `js/demo-data.js`, the seeded match notification (line 110)
- Modify: `css/airbnb.css`, adding a `.notif__go` rule next to `.mini-tag__go` (line 500) with the same size and stroke
- Modify: `css/style.css`, adding the base `.notif__go` rule if the base sheet needs it

**Interfaces:** none new.

- [ ] **Step 1: Point the messages to Browse**

- Line 503 and the demo seed: `A found item may match your lost "${name}". Open Browse found items to take a look.`
- Line 769: `We think we have your "${name}". Find ${ref} in Browse found items and file a claim.`

- [ ] **Step 2: Add a chevron to Inbox rows that open something**

When a notification has a `report_id` or `claim_id`, append `<svg class="notif__go" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>` to its row.

- [ ] **Step 3: Check it**

Run: `grep -rn "catalog\." js/`
Expected: no message text matches. The `api.catalog` and route-key code references stay.

As Ryan, the Inbox rows show chevrons, and the topbar on Browse reads `Browse found items`.

---

### Task 7: Docs match the build

**Files:**
- Modify: `README.md`, `PRODUCT.md`
- Modify: `DESIGN.md`, line 284

- [ ] **Step 1: Update the docs**

README.md:
- The sample accounts table gets the new names, in walkthrough order.
- The disposal note reads: `Disposal needs two different custodians, so sign in as Kasther Troi Segarra, approve, then switch to Christien Jimenez.`
- Mention "Switch demo account" and "Check permissions" under Notes.

PRODUCT.md:
- Custodians receive turnovers into "the storage locker in the New Academic Building".
- Tracked custody is a "storage location" (not a bin code).
- The student flow ends: "pickup from the guard on duty at the New Academic Building with a school ID and a signature".
- Administrators: "everything above except approving disposal, plus the activity log".
- Office accounts can't claim items.

DESIGN.md, line 284: drop "and bin codes".

- [ ] **Step 2: Check it**

Run: `grep -n "bin" README.md PRODUCT.md DESIGN.md`
Expected: no line that refers to storage bins.

---

### Task 8: Final walkthrough at both widths

- [ ] **Step 1:** Reload, then run `await runPermissionCheck()`, then press "Check permissions" in Testing tools. Expected: `failed` is `[]`, and the modal says every role is limited to its job.
- [ ] **Step 2:** Walk the six-account demo order at desktop width and again with `resize_window {preset: "mobile"}`. Take a screenshot of each role's Home at phone width. Then run `resize_window {preset: "desktop"}`.
- [ ] **Step 3:** Run `read_console_messages {onlyErrors: true}`. Expected: none.
