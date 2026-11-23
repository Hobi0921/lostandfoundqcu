# Roles, navigation and storage: design

Date: 2026-11-23
Status: reviewed, waiting for the team's approval

## Why

The capstone panel will test iFind QCU at the defense. They may watch a laptop demo, or they may open it on their own phones. Nobody knows which yet, so both have to hold up. Two things worry the team:

1. Some accounts can do things their role shouldn't. A panelist who finds this will score it as a security flaw.
2. The demo accounts are confusing. Nothing says what to try as each person, so the team feels lost, and a panelist would too.

The team also corrected two facts about the campus:

- There are no storage bins. Found items go in **one storage locker in the New Academic Building**.
- Pickup happens there too. The owner **approaches the guard on duty** and shows proof.

## Goals

- Each role can do exactly its job, as listed in the table below. The rules are enforced in the data layer, not just hidden in the menu.
- A panelist who signs in as any role sees a menu and phone tab bar made for that role.
- The sign-in page tells someone new which demo account to try, in what order, and what to do as each one.
- Storage and pickup match how the campus actually works.
- The naming mismatches the critique found are fixed.

## Non-goals

These are from the October 27 critique, but they aren't part of this work:

- the colour palette and status colours
- inline form errors and required-field markers
- the in-app disposal confirmation sheet, and undo after approving a claim
- the Browse filters taking up space on phones
- the hamburger button's position for students
- search or sort in Storage

## Anti-goals (a failure even if it technically works)

- Any student flow gets worse. Students and staff count equally (PRODUCT.md).
- Any role is locked out of its core job: a guard can't receive or release, or a custodian can't review.
- Switching demo accounts reloads the page. Data resets on reload, so a two-custodian disposal could never be shown.
- A permission is enforced only in the interface while the matching `api.*` call still allows it.

## Constraints

- Plain HTML, CSS and JavaScript, with no framework or build step (PRODUCT.md).
- `api.*` methods stand in for future server endpoints, and the views shouldn't need to change when they're replaced. So permission checks belong inside `api.*`, where the server procedure will run them.
- The demo data lives in `js/demo-data.js` and is testing-build only. Anything that exists only for the demo (the guide text, the account switcher) must disappear when that file is left out.
- Use the exact status words in PRODUCT.md.

## Approaches considered

1. **One permission table (chosen by the team).** A single `CAN` map near `ROLE` in `js/app.js` lists each action and the roles allowed to do it. Routes, menus, the tab bar, buttons, private-detail visibility and every `api.*` check read from it. It's one place to show the panel and one line to change a rule. It costs a somewhat larger change now, because the existing `CONSOLE_ROLES` and `REVIEW_ROLES` checks move over to it.
2. **Patch each spot.** Add the missing checks where they're needed. It's the smallest diff, but the rules end up in about fifteen places, which is how the current gaps happened. Not chosen.
3. **A separate app for office staff.** Dropped. It would duplicate most of the existing pages.

## Decided by the team

### Who can do what

| Action | Student, Faculty/Staff | Security Guard | Custodian | Administrator |
|---|---|---|---|---|
| Search found items (Browse) | ✓ | ✓ | ✓ | ✓ |
| Report a lost item | ✓ | — | — | — |
| Log a found item | ✓ | ✓ (works offline) | ✓ | ✓ |
| Claim an item | ✓ | — | — | — |
| My items | ✓ | — | — | — |
| Receive turnovers, see Storage, release pickups, Stats | — | ✓ | ✓ | ✓ |
| See private details: expected answers, distinguishing marks, who reported it | only on items they reported | — | ✓ | ✓ |
| Review claims, review matches | — | — | ✓ | ✓ |
| See the Disposal queue | — | — | ✓ | ✓ |
| Approve disposal | — | — | ✓ | — |
| Activity log | — | — | — | ✓ |
| Inbox | ✓ | ✓ | ✓ | ✓ |

- Office accounts do office work only and can't claim. A staff member who loses something brings it to a colleague in person. That's the answer to give the panel.
- Administrators can see Disposal but can't approve it, so the rule really is "two different custodians".

### Menus

```
Student / Faculty-Staff   Home · Browse · Report · My items · Inbox
Security Guard            Home · Browse · Log found item · Inbox
                          Office: Storage · Pickups · Stats
Custodian                 the guard's menu + Claims · Matches · Disposal
Administrator             the custodian's menu + Activity log
```

Phone tab bar: students keep today's five tabs. Office accounts get their own work, with "More" opening the existing sidebar menu:

```
Security Guard:            Home · Log found · Storage · Pickups · More
Custodian, Administrator:  Home · Storage · Claims · Pickups · More
```

The bell in the top bar still reaches the Inbox on every account.

### Storage and pickup

- One storage place: **the storage locker in the New Academic Building**. Students see that exact wording.
- Receiving has no input field. Staff open the item, check it, and click "Receive into storage". The system records who received it and when, and sets the keep-until date from the category (60, 90 or 180 days, unchanged).
- The storage place is stored on each custody record (as data), so a second locker later is a data change, not a code rewrite.
- Pickup: the owner claims online, answers the questions, and a custodian approves. Then the owner goes to the New Academic Building, approaches the guard on duty, and shows their school ID and proof. The guard records the release with a signature, as today. Guards still don't see the expected answers, because the custodian's approval is the ownership check.
- Hours shown to students: "Any time a guard is on duty in the New Academic Building."
- Review time is unknown. Hide that line until `CONFIG.office.reviewTime` is set, and never show a placeholder to students.

### Demo accounts

Rename the six demo accounts. Each keeps its role, ID and sample data:

| ID | Was | Now | Role |
|---|---|---|---|
| 1 | Juan Dela Cruz | Ryan Laxamana | Student |
| 2 | Ana Reyes | Loa Candaza | Student |
| 3 | Ramon Villanueva | Kasther Troi Segarra | Custodian |
| 4 | Liza Mendoza | Christien Jimenez | Custodian |
| 5 | Jose Bautista | Jellica Fontanilla | Security Guard |
| 6 | Carla Garcia | Reese Labuni | Administrator |

The sign-in page lists them in walkthrough order, each with a line saying what to try:

```
1  Ryan Laxamana · Student              Has a flash drive claim being checked and a possible match for a lost green tumbler
2  Kasther Troi Segarra · Custodian     Review Ryan's claim. Give the first disposal approval for the gray hoodie
3  Christien Jimenez · Custodian        Give the second disposal approval (it needs a different custodian)
4  Loa Candaza · Student                A motorcycle key claim is ready for pickup
5  Jellica Fontanilla · Security Guard  Receive the QCU ID turnover. Release Loa's motorcycle key
6  Reese Labuni · Administrator         See every action in the activity log
```

Loa comes before Jellica (my call, after the review). Switching accounts doesn't reload, so once Jellica releases the key, Loa would only see a closed case.

The testing build adds a "Switch demo account" button in the sidebar. It changes accounts without going back to the sign-in page, and without reloading.

### Naming fixes

- The Browse page's title becomes "Browse found items", and the sidebar uses the same words. The tab bar keeps "Browse".
- Messages stop mentioning a "catalog". Both notification texts in `js/app.js` and the seeded one in `js/demo-data.js` point to Browse instead.
- Inbox rows that open something get a chevron, so they look tappable.

## Calls I made (the team can change these)

- **Emails follow the new names**, e.g. `ryan.laxamana@qcu.edu.ph` and `reese.labuni@qcu.edu.ph`. Otherwise the sign-in page shows old names in the emails.
- **The walkthrough lines live in `js/demo-data.js`**, keyed by email, so the draft build has no guide.
- **A claim can't be reviewed or released by the person who filed it.** Today's rules make this unreachable, but someone's role can change (a student assistant who becomes a custodian). It costs one check each in `reviewClaim` and `releaseItem`.
- **Guards see an item's storage and keep-until date, but not its private details.** The receive window today shows "Hidden details" to everyone in the office. For guards, that box goes away.
- **"Reported it themselves" applies to students and faculty only.** A guard who logged an item, like Jellica with the motorcycle key, still doesn't see its expected answers or distinguishing marks. Otherwise the demo would show a guard reading the answer for the key they're releasing.
- **Every office role sees who reported an item** in To receive and the receive window, because staff need to know who is handing it over. The reporter's name stays hidden from students.
- **Offline reports from office accounts show on office Home.** Office accounts have no My items. The "Not sent yet" panel with "Send now" moves to the top of office Home for them, and after submitting a found item they land on Home instead of `mine`. Students keep it on My items, as today.
- **The self-check only tries blocked actions, from a button.** "Check permissions" goes under Testing tools. It tries each blocked action as a role that shouldn't have it, expects the permission error, and shows a pass/fail list. Blocked actions stop before writing, so the demo data stays as it is. Allowed actions are checked by walking the demo order in the browser instead. If a blocked attempt writes an audit row, the check doesn't log those attempts.
- **The words "Lost and Found office" no longer describe a place students go.** Every student-facing pickup line names the guard on duty at the New Academic Building. This covers the pickup steps, the item window, the approval notification, the Home "Recently found" caption and the tag card's hidden text. "Office" stays as the menu group name for staff.
- **Storage keeps its tabs** (To receive, In storage, All records). The Bin column goes. Items past their keep-until date get an "Overdue" marker in In storage, which the critique asked for.
- **Update PRODUCT.md and README.md to match.** In PRODUCT.md: bins become the storage locker, administrators can't approve disposal, the pickup flow names the guard. In README.md: the new names and emails, and the disposal note.

## How it should work (for the builder)

### Permission table

- Add a `CAN` map next to `ROLE`, one entry per row of the table above, and a helper such as `can(action, roleName = Session.role)`.
- `requireRole(actor, roles)` becomes, or is joined by, a check that takes an action name.
- Retire `CONSOLE_ROLES` and `REVIEW_ROLES` at their call sites. Don't keep two sources of truth.

### Routes

- Replace `roles:` on each `ROUTES` entry with the action it needs. For example, `mine` needs "My items" and `claims` needs "review claims".
- `canSee` reads `CAN`.
- The `report` route is open to every role. For office accounts it skips the lost/found chooser, opens the found form directly, and is labelled "Log found item".

### Data-layer checks

These `api.*` calls check `CAN` against the signed-in actor:

- **No check today:** `turnoverQueue`, `registry`, `pendingClaims`, `releaseQueue`, `matches`, `disposalQueue`, `hotspots`, `syncLog`, `consoleCounts`.
- **Need new rules:** `fileReport` (lost reports for students and faculty only), `fileClaim` (claim roles only), `approveDisposal` (custodians only).
- **`api.item(id)`:** decides private-detail visibility from the actor's role and ownership. Today the caller passes a `forStaff` flag, and that has to go.
- **`reportView`:** splits what's hidden today into custody info (office roles) and private details (custodians and administrators, plus the reporter).

### Interface

- The "This is mine" button shows only for roles that can claim.
- `renderNav` builds the sidebar and the tab bar per role, as described above. The office tab bar's "More" opens the existing sidebar menu.
- `officeTiles` filters by `CAN`. Office Home otherwise stays as it is.

### Storage

- Rename `custody_record.storage_code` to `storage_location` (the team's decision) and fill it from a new `CONFIG.office` value: "storage locker, New Academic Building". The team updates their ERD and planned MySQL schema to match. `database/schema.sql` isn't in this folder, so there's nothing in the repo to change for it.
- Remove the bin validation, the one-item-per-bin check, and the bin input from the receive window.
- Update every place that shows a bin. Each one has a `storage_code` reference in `js/app.js`: the Storage table, the Pickups list, the Disposal table, the item window, the release window header, and the receive toast.

### Demo

- Rename the accounts and their emails, plus the `retrieval_log` claimant name for the wallet.
- The account switcher reuses the existing in-page `signIn`. It never reloads.

### Check

- The "Check permissions" self-check (see Calls I made) covers blocked actions.
- Walk the six-account demo order in the browser, at desktop width and at phone width, to cover the allowed ones.

## Left to the builder

- Exact names of the `CAN` keys and the helper.
- The chevron icon, and how the "More" tab and the account switcher look, within the existing design tokens and components.
- Wording of the walkthrough lines and the new messages, keeping to PRODUCT.md's plain, calm voice.
- The order of the work.
