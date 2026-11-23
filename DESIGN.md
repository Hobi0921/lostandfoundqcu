---
name: iFind QCU
description: The lost and found for Quezon City University. Soft, dependable shelves of found things, coloured like the tags on them: manila card stock, ballpoint blue, and a stamp for the final no.
colors:
  office-paper: "#FAF7F0"
  office-surface: "#FFFFFF"
  office-raised: "#F3EEE2"
  office-pressed: "#EAE3D3"
  office-hairline: "#E3DCCB"
  office-hairline-soft: "#EDE7D9"
  office-border: "#8A8170"
  office-ink: "#1E1B16"
  office-ink-body: "#3A342B"
  office-ink-muted: "#645C4E"
  ballpoint: "#2340C8"
  ballpoint-pressed: "#1A31A0"
  ballpoint-disabled: "#D3D9F2"
  ballpoint-wash: "#E6EAFB"
  tag-string: "#D9480F"
  manila: "#EFE3C6"
  manila-deep: "#D9B97A"
  manila-ring: "#C9AE76"
  manila-ink: "#1E1B16"
  manila-muted: "#4A4236"
  status-green: "#1F7A3A"
  status-amber: "#8A5A00"
  status-red: "#B3261E"
  night-desk: "#13110E"
  night-surface: "#1C1915"
  night-raised: "#26221C"
  night-pressed: "#302B24"
  night-hairline: "#36302A"
  night-hairline-soft: "#2A2520"
  night-border: "#746B5B"
  night-ink: "#F4EFE5"
  night-ink-body: "#DCD4C4"
  night-ink-muted: "#B0A693"
  night-ballpoint: "#9DB0FF"
  night-ballpoint-pressed: "#B9C7FF"
  night-ballpoint-label: "#0D1433"
  night-tag: "#2B261D"
  night-tag-string: "#F07A3E"
  night-status-green: "#5FD38A"
  night-status-amber: "#F2B544"
  night-status-red: "#FF8A80"
typography:
  display:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, Roboto, sans-serif"
    fontSize: "clamp(2rem, 4vw, 3rem)"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.02em"
  hero:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "clamp(1.75rem, 3.4vw, 2.5rem)"
    fontWeight: 700
    lineHeight: 1.15
    letterSpacing: "-0.02em"
  headline:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "0em"
  title:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "1.375rem"
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: "-0.01em"
  card-title:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "0em"
  body:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: "0em"
    fontFeature: "\"tnum\""
  button:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 500
    lineHeight: 1
    letterSpacing: "0em"
  label:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.3
    letterSpacing: "0em"
  micro:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: "0em"
rounded:
  chip: "4px"
  button: "8px"
  card: "14px"
  panel: "20px"
  pill: "100px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  base: "16px"
  lg: "20px"
  xl: "24px"
  xxl: "32px"
  section: "40px"
components:
  button-primary:
    backgroundColor: "{colors.ballpoint}"
    textColor: "{colors.office-surface}"
    typography: "{typography.button}"
    rounded: "{rounded.button}"
    padding: "0 24px"
    height: "48px"
  button-primary-pressed:
    backgroundColor: "{colors.ballpoint-pressed}"
    textColor: "{colors.office-surface}"
    rounded: "{rounded.button}"
  button-primary-disabled:
    backgroundColor: "{colors.ballpoint-disabled}"
    rounded: "{rounded.button}"
  button-primary-night:
    backgroundColor: "{colors.night-ballpoint}"
    textColor: "{colors.night-ballpoint-label}"
    typography: "{typography.button}"
    rounded: "{rounded.button}"
    padding: "0 24px"
    height: "48px"
  button-secondary:
    backgroundColor: "{colors.office-surface}"
    textColor: "{colors.office-ink}"
    typography: "{typography.button}"
    rounded: "{rounded.button}"
    padding: "0 24px"
    height: "48px"
  button-small:
    typography: "{typography.label}"
    rounded: "{rounded.button}"
    padding: "0 16px"
    height: "36px"
  search-bar:
    backgroundColor: "{colors.office-surface}"
    textColor: "{colors.office-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.pill}"
    padding: "8px"
    height: "64px"
  text-input:
    backgroundColor: "{colors.office-surface}"
    textColor: "{colors.office-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.button}"
    padding: "10px 14px"
    height: "52px"
  card:
    backgroundColor: "{colors.office-surface}"
    textColor: "{colors.office-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.card}"
    padding: "24px"
  item-tag:
    backgroundColor: "{colors.manila}"
    textColor: "{colors.office-ink-muted}"
    typography: "{typography.card-title}"
    padding: "20px 14px 18px 40px"
  item-tag-night:
    backgroundColor: "{colors.night-tag}"
    textColor: "{colors.night-ink-muted}"
  item-tag-lost:
    backgroundColor: "{colors.office-raised}"
    textColor: "{colors.office-ink-muted}"
  feature-manila:
    backgroundColor: "{colors.manila}"
    textColor: "{colors.manila-ink}"
    rounded: "{rounded.card}"
  status-chip:
    backgroundColor: "{colors.office-surface}"
    textColor: "{colors.office-ink}"
    typography: "{typography.micro}"
    rounded: "{rounded.pill}"
    padding: "4px 10px"
  badge:
    backgroundColor: "{colors.office-pressed}"
    textColor: "{colors.office-ink}"
    typography: "{typography.micro}"
    rounded: "{rounded.chip}"
    padding: "3px 8px"
  unread-count:
    backgroundColor: "{colors.office-ink}"
    textColor: "{colors.office-paper}"
    typography: "{typography.micro}"
    rounded: "{rounded.pill}"
  nav-link:
    textColor: "{colors.office-ink-muted}"
    typography: "{typography.label}"
    padding: "0 12px"
    height: "36px"
  nav-link-current:
    textColor: "{colors.office-ink}"
    typography: "{typography.label}"
  toast:
    backgroundColor: "{colors.office-ink}"
    textColor: "{colors.office-paper}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "12px 20px"
---

# Design System: iFind QCU

## Overview

**Creative North Star: "The Found Shelf"**

iFind lays found things out like a well-kept shelf in the Lost and Found office: each item sits on its own soft surface, tagged, easy to scan, and in order. The system borrows the warmth of a marketplace (rounded cards, a pill search bar, one clear action colour) but serves a workflow. Behind every friendly card is a custody record, a storage location (the storage locker) and a retention deadline, so the order has to show. It should feel **soft and dependable**: rounded, quiet and reassuring, with nothing shouting except the one action a person came to take.

The palette, **Manila & Ballpoint**, comes from the objects on that shelf. Found items wear **manila**, the card stock of a luggage tag. Actions are written in **ballpoint blue**, the pen on the office logbook. A **stamp red** is kept for the only two final "no" outcomes. It ships in two composed themes: **Office Desk** (warm paper, white cards, near-black ink) and **Night Desk** (warm charcoal with softened ink, not navy). Manila stays lit manila with dark ink in both, so the brand reads the same at noon and at night. A sun/moon toggle switches themes. By default the page follows the device setting, and it cross-fades on change instead of flashing.

Density is moderate. Item grids sit close together (16px gaps) so a phone shows several tags per scroll, while page bands get room to breathe (40px). Motion is physical and calm: critically damped springs, press-down feedback, and a modal that grows out of the card that opened it.

**Key Characteristics:**
- The luggage tag is the brand. Its manila card stock colours found items and the few feature moments.
- Ballpoint blue is the only action colour, so an action can never be mistaken for an alert.
- Status colours have one meaning each: green is good news, amber is waiting, red is a final no, and normal states are neutral.
- Cards sit white-on-paper (or charcoal-on-charcoal), separated by hairlines rather than shadows.
- Modest type weights. Headlines sit at 28px/700, not poster sizes.
- Springs with no overshoot. Everything can be grabbed and reversed mid-motion.

## Colors

Warm, restrained neutrals; one action colour; one brand surface; status as text.

### Primary
- **Ballpoint** (light) / **Night Ballpoint** (dark): the only action colour. It fills primary buttons, the round Search button and the arrow on "I lost something", and marks links, focus rings, text selection, the active tab and switches. White labels on Ballpoint are 7.96:1; Night Ballpoint takes a deep-ink label (8.66:1). Pressed deepens in light and brightens in dark. Disabled fades to Ballpoint Disabled.

### Secondary
- **Manila**: the luggage tag's card stock and the brand surface. It's the fill of found-item tags in light, and the lit feature surface in both themes: the sign-in tag, the first due task on the staff dashboard, a tag that may be yours, the possible-match mini-tag, and the match note in an item window. Feature surfaces use a diagonal gradient from Manila into **Manila Deep**, always with **Manila Ink** text (9.1:1 even at the deep end) and **Manila Muted** for secondary text (5.3:1 at the deep end).
- **Night Tag**: found-item tags at night are the same stock, unlit. Only feature moments get lit manila.
- **Tag String** (light) / **Night Tag String** (dark): a graphic accent for the logo mark only, never text.

### Tertiary
- **Status colours**, with one meaning each:
  - **Green** (good news): Ready for pickup, Returned, Picked up, approved claims.
  - **Amber** (waiting on someone): Being checked, Claim in review, Awaiting turnover, Awaiting 2nd approval, Possible match.
  - **Stamp red** (a final no): Not approved and Disposed only.
  - **Neutral** (normal, not alarming): Still looking, In custody, Retained.

  Each appears as text or a dot on a pale tint (all at least 4.5:1). Light and dark have their own values.

### Neutral
- **Office Paper** / **Night Desk**: the page ground.
- **Office Surface** / **Night Surface**: cards, panels, inputs and the search bar.
- **Office Raised, Office Pressed** / **Night Raised, Night Pressed**: soft fills, the home search band, neutral badges, tracks, and pressed states.
- **Office Ink, Ink Body, Ink Muted** / **Night Ink, Ink Body, Ink Muted**: headings and labels; long-form text; secondary text and meta. Night Ink is softened cream, not pure white, for long sessions.
- **Hairline / Hairline Soft** (both themes): the 1px edges between cards and page, and row dividers.
- **Office Border / Night Border**: field and control edges, at least 3:1 against their surfaces.

### Named Rules
**The Manila Is the Brand Rule.** Manila belongs to tags and to the moments when something here is yours or needs you first. It is never a page or section background, and it always carries dark Manila Ink, in both themes.

**The One Voice Rule.** Ballpoint is the only filled action colour. Unread counts are ink, not Ballpoint, because a count is information, not an action.

**The Red Means No Rule.** Stamp red marks only "Not approved", "Disposed" and form errors (a field that needs fixing), always with an icon or text. A normal state ("Still looking", "In custody") is never red, an action is never red-filled, and a required marker is Ballpoint, not red.

**The Status-Is-Text Rule.** Status colour lives in text and small dots on tinted chips. Never fill a card or button with a status colour.

**The Not-By-Colour-Alone Rule.** Wherever colour encodes data, a second cue carries it too. In Stats, Lost is hatched and Found is solid.

## Typography

**Display Font:** Inter (with system-ui, -apple-system, Segoe UI, Roboto fallbacks)
**Body Font:** Inter

**Character:** One family carries everything, at modest weights. Hierarchy comes from size and a 600/700 weight step, not from a contrasting display face. Tabular figures keep counts and dates aligned.

### Hierarchy
- **Display** (700, clamp 32–48px, line-height 1.1, -0.02em): the sign-in headline only.
- **Hero** (700, clamp 28–40px, line-height 1.15, -0.02em): the home search band's "Lost something?".
- **Headline** (700, 28px, line-height 1.25): page titles, the staff greeting and KPI numbers. Drops to 18px/600 in the slim mobile top bar.
- **Title** (600, 22px, line-height 1.2): section heads ("Your items", "Recently found"), modal titles, choice cards.
- **Card title** (600, 16px, line-height 1.25): item names on tags and list rows.
- **Body** (400, 15px, line-height 1.5): running text, descriptions and meta. Keep paragraphs under about 64ch.
- **Label** (600, 13px): field labels, nav links, chips and small buttons.
- **Micro** (600, 12px): status chips, badges and tag reference codes.

### Named Rules
**The Modest Headline Rule.** No text exceeds 48px. Content and cards carry the hierarchy; type stays calm.

**The No Tracking Rule.** Letter-spacing stays at 0 except the two largest roles (-0.02em). Never add positive tracking or uppercase labels.

## Layout

On wide screens (above 1100px) the shell is a sticky **top bar**: the wordmark on the left, the everyday links (Home, Browse, Report, My items, Inbox) in the middle, and the theme toggle, testing tools, name and Sign out on the right. Staff accounts get a second row, the **Office strip** (Storage, Claims, Pickups, Matches, Disposal, Stats), under a hairline. Content sits in a centred column capped at 1240px, with 16–30px side gutters that scale with the viewport.

Between 861px and 1100px the links move into a **left drawer**. It can be swiped closed: it tracks the finger 1:1 and projects the flick's momentum to decide whether to close. A slim sticky bar holds the menu button and the page title. At 860px and below, a **floating pill tab bar** sits above the bottom edge with the five everyday pages. At 600px and below, grids collapse to one column and modals become **bottom sheets** that can be dragged down to dismiss.

Rhythm: 16px between cards in a grid, 24px inside cards, and 40px between page sections. Item tags flow in an auto-fill grid of cards at least 260px wide.

### Named Rules
**The Dense Shelf Rule.** Item grids stay tight (16px gaps) so several tags show per scroll. Breathing room belongs between sections, not between items.

## Elevation & Depth

The system is flat at rest. Cards separate from the page with a 1px hairline edge (an inset box shadow) or a soft tonal fill, never a drop shadow. There is **one shadow tier**, and it appears only when something genuinely floats: the search bar, status chips over a tag, hovered cards, menus, toasts and the floating tab bar. Modals add a warm dimmed scrim behind them. Translucent chrome (the top bar and tab bar) blurs the content scrolling under it.

### Shadow Vocabulary
- **Lift, Office Desk** (`0 0 0 1px rgba(30,27,22,.03), 0 2px 6px rgba(30,27,22,.05), 0 4px 8px rgba(30,27,22,.10)`): the single floating tier, tinted warm.
- **Lift, Night Desk** (`inset 0 .5px 0 rgba(255,240,220,.08), 0 10px 30px rgba(0,0,0,.45)`): the dark equivalent. A faint warm top edge reads as light catching a raised surface.
- **Card edge** (`inset 0 0 0 1px` hairline): the at-rest border on every card, panel and tile.

### Named Rules
**The Float-Means-Float Rule.** A shadow means the thing is above the page: menus, toasts, the search bar, hovered cards. Cards resting on the shelf get a hairline, not a shadow.

## Shapes

Soft and consistent. Every interactive element is rounded, and radius grows with the size of the surface:
- **Chips and badges:** 4px.
- **Buttons and inputs:** 8px.
- **Cards and tiles:** 14px.
- **Panels, modals and the home band:** 20px.
- **Search bar, toasts, status chips and nav pills:** fully round.

The one exception is the **luggage tag**. Item cards keep a notched left edge (two 22px corner cuts) with a punched hole, so a found item reads as a tagged, reclaimable thing. The notch is drawn with `clip-path`. Because clip-path also clips borders and shadows, tags separate from the page by fill (manila against paper), not by edge lines.

## Components

### Buttons
Soft and dependable: one clear primary, everything else outlined.
- **Shape:** gently rounded (8px), 48px tall. Small buttons are 36px.
- **Primary:** Ballpoint with a white label in light, Night Ballpoint with a deep-ink label in dark. Labels are 16px/500.
- **Pressed:** the button scales to 97% on pointer-down (100ms) and shifts to its pressed colour. Feedback comes on press, not on release.
- **Secondary:** a surface fill with a 1px ink outline. Danger buttons use the same shape with a stamp-red outline and red text. The "complete" action is an ink fill.
- **Focus:** a 2px Ballpoint ring offset from the button by a 2px page-coloured gap.

### Chips
- **Status chip:** a fully round chip with a 6px status dot and 12px/600 text, floating with the lift shadow. Used on item tags and the sign-in tag.
- **Badge:** a 4px-radius label. Neutral by default (Pressed fill, ink text). Status variants put status-coloured text on a pale tint: green, amber or red. There is no blue status.
- **Unread count:** an ink pill with paper-coloured numerals, in the nav, the bell and the tab bar.

### Cards / Containers
- **Corner Style:** 14px for cards and tiles, 20px for panels and modals.
- **Background:** Office Surface (white) on paper in light, Night Surface on charcoal in dark, separated by a hairline.
- **Shadow Strategy:** hairline at rest. The lift shadow appears on hover for tappable cards (see Elevation & Depth).
- **Internal Padding:** 20–24px.

### Inputs / Fields
- **Style:** 52px tall, 8px radius, a 1px Border outline (3.85:1 in light, at least 3.3:1 in dark). White fill in light, a charcoal well (Night Desk) in dark.
- **Focus:** the outline thickens to 2px of ink, with no glow.
- **Labels:** 13px/600 above the field, with a Ballpoint asterisk on required fields and an "optional" tag on the rest. Hints sit below at 13px.
- **Errors:** checked when a field is left (once touched) and re-checked as you type until fixed. The error sits under its field (13px/600 stamp red with an alert icon), tied by `aria-invalid` and `aria-describedby`, and the field gets a 2px red edge. On submit, a summary at the top of the form (pale red tint, 1px red ring) takes focus and lists every problem as a link to its field.
- **Groups:** long forms are split into labelled fieldsets (the report form: "The item", "Where and when", "Security question").

### Navigation
- **Top bar:** translucent warm paper or charcoal, blurring the content under it. Links are 13px/600 in Ink Muted, and the current page turns Ink with a 2px ink underline. Unread counts are ink pills.
- **Drawer and tab bar:** in the drawer, the current page is a soft filled row. In the floating tab bar, it is a Ballpoint Wash pill with Ballpoint text.

### Search Bar (signature)
The home band's pill search: a 64px fully round field on the surface with the lift shadow, ending in a round Ballpoint Search button. Focus draws a 2px ink ring around the whole pill.

### Item Tag (signature)
The luggage-tag card for every item:
- **Shape:** a notched left edge with a punched hole and a 64px thumbnail showing the category icon (or photo). Beside it, the 16px/600 name, then the reference code and category ("F-0005 · Tumblers and bottles"). Across the full width below, one location-and-date line ("Found in Belmonte · 2 days ago"), then the status chip.
- **Fill:** found tags are Manila in light and Night Tag in dark. Lost reports are plain Raised paper.
- **A tag that may be yours** is lit manila in both themes, deepening diagonally into Manila Deep. Its chip says "May be your Green tumbler".
- **Chip:** says what the item means to the viewer first ("Your claim: Being checked", "May be your Green tumbler"), otherwise the item status.
- **Focus:** a Ballpoint ring drawn as an even-odd polygon so it follows the notch; an outline would be clipped.
- **Motion:** on hover and press the tag swings −1.5° from its hole, the way a tag hangs from a string, with spring easing. Opening it grows the item modal out of that tag.

### Feature Surfaces (signature)
The sign-in tag, the first due task on the staff dashboard, the possible-match mini-tag and the match note are **lit manila** in both themes. Inside them, every text, chip and focus colour re-maps to the light values (Manila Ink, Manila Muted, white chips, Ballpoint focus), so they read identically on paper and on charcoal. At most one feature surface per screen besides matched tags; the sign-in page has one.

### Toast
A fully round pill rising from the bottom centre with a coloured status dot. Ink with paper text in light, Night Pressed with ink in dark. It enters and leaves along the same path.

## Do's and Don'ts

### Do:
- **Do** keep Ballpoint the only filled action colour, in both themes.
- **Do** use Manila for tags and for the moments when something is the viewer's or needs them first, always with Manila Ink on it.
- **Do** colour statuses by meaning: green good news, amber waiting, red only Not approved and Disposed, neutral for normal states.
- **Do** give data a second cue besides colour (hatched Lost, solid Found).
- **Do** keep field and control edges at 3:1 or better, and text at 4.5:1 (3:1 for large text).
- **Do** separate resting cards with a 1px hairline, and save the lift shadow for things that float.
- **Do** keep item grids at 16px gaps and section spacing at 40px.
- **Do** use the exact status words from the product ("Still looking", "Being checked", "Ready for pickup") on chips and badges.
- **Do** give every tappable element press feedback (a scale to 96–98%) on pointer-down.
- **Do** animate with critically damped springs, and start any interrupted animation from where it currently is on screen.
- **Do** support both themes for every new component by using the role tokens (canvas, surface, ink, accent, the status colours), not raw hex.

### Don't:
- **Don't** fill buttons, badges or unread counts with red, or colour a normal state red.
- **Don't** use Manila as a page or section background, or put white text on it.
- **Don't** bring back gradients beyond the single manila feature gradient.
- **Don't** set any text above 48px, or add positive letter-spacing or uppercase labels.
- **Don't** fill cards or buttons with status colours. Status lives in text, dots and pale tints.
- **Don't** add drop shadows to cards resting on the page.
- **Don't** put borders or shadows on the luggage tag. Its clip-path cuts them off. Separate it by fill.
- **Don't** introduce a second font family. Inter carries every role.
