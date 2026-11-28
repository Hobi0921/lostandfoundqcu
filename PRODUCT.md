# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

iFind QCU serves the whole Quezon City University campus, and **students and office staff count equally** when design trade-offs come up. Neither side's workflow should be made worse to help the other.

- **Students and Faculty/Staff** (roles `Student`, `Faculty/Staff`): someone who has just lost something, or found something, on campus. They search items that were turned in, report lost or found items, file claims, and pick items up with their school ID. They are often anxious about a lost item and short on time between classes.
- **Custodians** (Office of Student Affairs): manage the Lost and Found office. They receive turnovers into the storage locker in the New Academic Building, review claims against the verification answers, release items, review possible matches, and approve disposal. They cannot report lost items or claim items.
- **Security Guards**: receive items turned in around campus and release items to their owners. They may log turnovers away from a reliable connection. They cannot report lost items or claim items.
- **Administrators** (MIS Office): everything above except approving disposal, plus the activity log. They cannot report lost items or claim items.

## Product Purpose

The one lost-and-found system for QCU. Every item turned in on campus is logged, stored and traceable, so owners find their things faster and the office can show where every item is and what happened to it.

Success means:
- Lost items get back to their real owners, and only to them.
- Students can tell quickly, without visiting the office, whether their item has been turned in.
- Staff can run the intake, claim, release and disposal workflow without paper logs.
- Every action is accountable.

## Positioning

A campus-specific workflow, not a generic bulletin board of lost and found posts:

- **Proof of ownership:** owners answer verification questions about details only they would know before a claim is approved.
- **Tracked custody:** each item is assigned a storage location and carries a retention deadline set by its category.
- **Two-person disposal:** disposing of an item requires two *different* custodians to approve it.
- **Offline intake:** reports are saved while offline and sent automatically when the connection returns.
- **Campus-only accounts:** sign-in is restricted to the university's `@qcu.edu.ph` accounts.

## Operating Context

- **Student flow:** report or search → (found item) turnover to the office → custody in the storage locker → the owner files a claim and answers the verification questions → a custodian reviews it → pickup from the guard on duty at the New Academic Building with a school ID and a signature.
- **Retention:** 180 days for Electronics, IDs and cards, and Keys; 60 days for Clothing, Tumblers and bottles, and Umbrellas; 90 days for everything else. After that, items enter the disposal queue.
- **Campus locations:** items are tied to campus buildings (Bautista, New Academic, Belmonte, Open Grounds, Admin, Korphil) plus a free-text exact spot.
- **Devices:** students mostly use phones; staff mostly work at a desk. Guards may log items away from a stable connection.
- **Notifications:** an in-app inbox tells users about claim decisions and possible matches.

## Capabilities and Constraints

- **Capstone status:** iFind QCU is a capstone/thesis project. It is not yet commissioned or deployed by the university.
- **Current build:** plain HTML, CSS and JavaScript front end (no framework or build step) on a PHP 8.2 JSON API (`api/index.php`) over MySQL (XAMPP's MariaDB 10.4) through PDO prepared statements. The business rules and role permissions live in PHP. Database triggers write the audit log and enforce disposal: two different custodians must approve, and only after the retention deadline.
- **Authentication:** password sign-in with `@qcu.edu.ph` demo accounts and a server session. Roles come from the USER table. Students can create an account from the sign-in page with a school ID photo; it stays pending until an administrator approves it in the Sign-ups tab.
- **Password recovery:** an administrator resets a forgotten password in person (temporary password shown once, must be replaced at next sign-in). Signed-in users can change their own.
- **Demo data:** seeded into the database by `npm run db:reset`. With `testing` on in `config.php`, "Testing tools" offers "Pretend I'm offline", "Check permissions" and "Reset demo data" (administrators).
- **Interface language:** English only, written in plain English.
- **Terminology** (use these exact words in the interface):
  - Item statuses: "Still looking", "Awaiting turnover", "In custody", "Claim in review", "Ready for pickup", "Returned", "Disposed".
  - Claim statuses: "Being checked", "Ready for pickup", "Not approved", "Picked up".
- **Undecided:**
  - Deployment target and hosting.
  - Whether the university adopts the system after the defense.

## Brand Commitments

- **Name:** "iFind QCU". The site refers to "Quezon City University" by name.
- **Identity:** iFind has its own identity. Official QCU branding (logo, seal, colours) is **not** required.
- **Voice:** plain, calm, helpful English. Short sentences and direct instructions, e.g. "Bring your school ID to the guard on duty at the New Academic Building."
- **Motif:** the existing luggage-tag motif for item cards is the product's own, and future work may keep it.

## Evidence on Hand

- **Sample data only:** six demo accounts (two students, two custodians, one guard, one administrator) and sample items, claims and verification questions in the database seed.
- **Nothing gathered yet:** there are no real users, usage numbers, testimonials, survey results or usability-test findings. Do not invent any. Usability evaluation for the capstone has not happened yet.

## Product Principles

1. **Return items to the right person.** Ownership is proven, not assumed. Speed never bypasses verification, the two-person disposal rule, or the audit log.
2. **Equal care for both sides.** Students on phones and staff at desks are both primary users. Each flow should feel built for whoever is doing it.
3. **Clear status, always.** At any moment a user should know where their item or claim stands and what happens next, in the product's own plain status words.
4. **Works on a real campus.** Unreliable connections, small screens, and staff doing repetitive intake all day are normal conditions, not edge cases.
5. **Defensible in front of a panel.** The capstone is judged on usability, functionality, design and security together. Every workflow should be demonstrable end to end and hold up to scrutiny.

## Accessibility & Inclusion

No formal standard (such as WCAG) is required by the school or panel. Usability is part of the evaluation, though, so sensible baseline accessibility is expected:
- readable contrast
- keyboard and screen-reader access
- tap targets sized for phones
- respect for reduced-motion and similar device settings
