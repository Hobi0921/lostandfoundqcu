# Real Microsoft sign-in: design

Date: 2026-11-23
Status: approved by the team

## Why

QCU accounts are Microsoft school accounts, for example `25-0244@qcu.edu.ph`. Today sign-in is simulated: you type an email, and a new account gets the student ID as its name ("25-0244"). The team wants:
- the real Microsoft sign-in page
- the person's real name as the account name
- the student ID kept as the school ID, never as the name

## Goals

- "Sign in with Microsoft" opens Microsoft's own sign-in page and signs the person in to iFind with their QCU account.
- Only QCU accounts get in: the `@qcu.edu.ph` domain and QCU's tenant.
- The account name is the name on the Microsoft profile. The student ID from the email (`25-0244`) fills the school ID.
- The team can demo the whole app before the MIS Office sends the app values, and on defense day if Microsoft or the network fails.

## Non-goals

- A server, real database, or server-side token check. They stay "planned", as PRODUCT.md says.
- Signing the person out of Microsoft itself (Teams, Outlook) when they sign out of iFind.
- An admin screen for assigning roles.

## Anti-goals

- Any account is named "25-0244" or any other bare ID.
- A non-QCU Microsoft account gets in.
- The demo accounts stop working, or the testing build can't run without the MIS values.
- An app secret ends up in the code. A browser app has none, and the two values from MIS are not secrets.

## Approaches considered

1. **Microsoft's sign-in library for web pages (MSAL Browser), chosen.** It's Microsoft's supported way for a single-page app to sign people in. It handles the redirect, PKCE and the token cache.
2. **Hand-written OAuth sign-in flow (PKCE).** Rejected. It means more code and more ways to get security wrong, which is exactly what the panel will question.
3. **Keep it simulated.** Rejected by the team. They want the real login page.

## Decided by the team

- The real Microsoft login page is used.
- The **QCU MIS Office registers iFind** in QCU's Microsoft Entra ID and provides the **Application (client) ID** and the **Directory (tenant) ID**.
- The account name comes from Microsoft, and the student ID goes only in the school ID.
- The demo accounts stay in the testing build as the backup.

## How it works

### Settings

`CONFIG.microsoft = { clientId: '', tenantId: '' }` in `js/app.js`. The team pastes in the two values from MIS. The authority is `https://login.microsoftonline.com/<tenantId>`, so only QCU's tenant can sign in.

### Sign-in page

- The email box goes away, leaving one "Sign in with Microsoft" button.
- It uses the redirect flow, not a pop-up, because phones often block pop-ups. Sign-in happens before any data is entered, so the page reload on return is fine.
- While `clientId` or `tenantId` is empty, the button is disabled, with a note: "Microsoft sign-in isn't set up yet. Use a demo account below." The demo account cards stay in the testing build.
- If the library fails to load, or the device is offline, the button shows a plain message instead of failing silently.

### After Microsoft returns

From the ID token claims:
- `preferred_username` must end in `@qcu.edu.ph`, and `tid` must equal `CONFIG.microsoft.tenantId`. Otherwise sign-in is refused with "Use your QCU Microsoft account."
- The **email** is `preferred_username`, lower-cased.
- The **school ID**: if the email's local part matches `^\d{2}-\d{4}$`, that's the school ID, for example `25-0244`.
- The **name**: use the `given_name` and `family_name` claims when both are present. MIS can turn these on as optional claims. Otherwise split the `name` claim:
  - "LAST, FIRST" (with a comma): the text before the comma is the last name.
  - Otherwise the last name starts at the first surname particle after the first word. The particles are de, del, dela, de la, delos, de los, san, sta, sta., santa, da, dos, van, von. So "Juan Dela Cruz" gives "Juan" and "Dela Cruz".
  - Otherwise the last word is the last name.
  - A name in ALL CAPS is title-cased.
  - This is the builder's call, made so common Filipino names come out right.

### Role on first sign-in

- `CONFIG.startingRoles` (an existing email → role map) wins, which is how custodians, guards and the administrator get their roles for now.
- Otherwise, a student-number email becomes `Student`, and any other email becomes `Faculty/Staff`.

### Missing name

If the `name` claim is missing, empty, or looks like an ID (it matches `^\d{2}-\d{4}$` or equals the email's local part), iFind shows a one-time "What's your name?" step (first and last name) before the app opens.

### Remembering names and sign-ins

The prototype's data resets on every reload. To avoid asking for the name each time, the typed name is kept in `localStorage`, keyed by email, as a stand-in for the USER row. This gets a `shortcut:` comment. A Microsoft name, when present, always wins and updates the account at each sign-in.

On page load, MSAL's cached account signs the person back in silently, the same way `Session.restore` works for demo accounts.

### Sign out

Signing out clears iFind's session and MSAL's local cache for this site only. It doesn't sign out of Microsoft.

### Docs

- README: how to fill in `CONFIG.microsoft`.
- PRODUCT.md: the authentication line no longer says "simulated" for Microsoft sign-in.

## What the MIS Office does

1. In the Microsoft Entra admin center, go to **App registrations** → **New registration**.
   - Name: iFind QCU.
   - Supported accounts: this organization only.
2. Platform: **Single-page application**. Redirect URI: `http://localhost:8000`, plus the hosted address later.
3. Permissions: the default `openid`, `profile`, `email` and `User.Read`. Grant admin consent, so students don't see an approval screen.
   - Optional, under Token configuration: add the `given_name` and `family_name` optional claims to the ID token, so names split exactly.
4. Send the team the **Application (client) ID** and the **Directory (tenant) ID**.

## Left to the builder

- The MSAL Browser version: pin an exact, established 3.x or 4.x release from cdn.jsdelivr.net.
- Exact copy for the messages, in the PRODUCT.md voice.
- How the name step looks, using existing form components.
- Testing without real MIS values: unit-test the claim → account mapping with sample claims. That includes ID-looking names, a non-QCU domain, a wrong `tid`, a staff email in `startingRoles` and a faculty email.
