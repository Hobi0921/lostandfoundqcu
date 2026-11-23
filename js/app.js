/* ==========================================================
   iFind QCU | app.js  (client tier prototype)

   1. Utilities
   2. Mock database (one array per ERD table)
   3. Seed data
   4. Data layer: transactions, audit trigger, stored procedures
   5. Offline intake buffer (IndexedDB)
   6. Session, navigation and routing
   7. Views
   8. Modals
   9. Global events and boot

   The mock database in section 2 stands in for the MySQL
   server. Every write goes through transaction(), so when the
   real backend exists, replace the body of each api.* method
   with a fetch() to your endpoint. The views don't need to change.
   ========================================================== */
'use strict';

/* ---------- 0. Settings ---------- */
const CONFIG = {
  allowedDomain: 'qcu.edu.ph',
  /*
   * Drafting only: gives a role to an account the first time it signs in,
   * so you can reach the office pages before the database exists.
   * Example: 'your.name@qcu.edu.ph': 'Administrator'
   * With a real backend, roles come from the USER table instead.
   */
  startingRoles: {
  },
  /*
   * Where items are kept and how students pick them up. Shown in "How pickup
   * works" and the item window. An empty value leaves its sentence out.
   */
  office: {
    storage: 'storage locker, New Academic Building',
    pickup: 'the guard on duty at the New Academic Building',
    hours: 'Any time a guard is on duty in the New Academic Building',
    reviewTime: '', // e.g. '1 to 2 school days'
  },
};

/* ---------- 1. Utilities ---------- */
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
/** Escape every user-supplied value before it goes into innerHTML. */
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ESCAPES[c]);

const nowIso = () => new Date().toISOString();
const daysAgo = (n) => new Date(Date.now() - n * 86400000).toISOString();
const addDays = (iso, n) => new Date(new Date(iso).getTime() + n * 86400000).toISOString().slice(0, 10);
const todayStr = () => new Date().toISOString().slice(0, 10);
const fmtDate = (iso) => (iso ? new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—');
/** "today", "yesterday", "3 days ago", then the date once it's two weeks old. */
const relDate = (iso) => {
  if (!iso) return '—';
  const start = (d) => { const x = new Date(d); x.setHours(0, 0, 0, 0); return x; };
  const days = Math.round((start(Date.now()) - start(iso)) / 86400000);
  if (days <= 0) return 'today';
  if (days === 1) return 'yesterday';
  return days < 14 ? `${days} days ago` : fmtDate(iso);
};
/** "Belmonte Building" → "Belmonte", for tight meta lines; the modal keeps the full name. */
const shortBuilding = (name) => String(name ?? '').replace(/ Building$/, '');
const fmtDateTime = (iso) => (iso ? new Date(iso).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—');
const daysUntil = (dateStr) => Math.ceil((new Date(dateStr + 'T23:59:59') - Date.now()) / 86400000);
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const normalize = (s) => String(s ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
const words = (s) => new Set(normalize(s).split(/[^a-z0-9]+/).filter((w) => w.length > 2));

function uuid() {
  if (crypto.randomUUID) return crypto.randomUUID();
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 0x0f) | 0x40;
  b[8] = (b[8] & 0x3f) | 0x80;
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

const refCode = (r) => `${r.report_type === 'lost' ? 'L' : 'F'}-${String(r.report_id).padStart(4, '0')}`;
const safeImg = (src) => (typeof src === 'string' && /^data:image\/(png|jpe?g|gif|webp);base64,/.test(src) ? src : '');

/* ---------- Motion helpers ---------- */
const prefersReducedMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const SUPPORTS_LINEAR_EASING = CSS.supports('transition-timing-function', 'linear(0, 1)');

/**
 * A spring as a Web Animations easing + duration. Uses Apple's two designer
 * parameters: response (seconds to reach the target; not a fixed duration)
 * and damping (1 = no overshoot). velocity is relative, in 1/s: the gesture's
 * px/s divided by the distance still to travel (see relativeVelocity).
 */
function spring({ response = 0.4, damping = 1, velocity = 0 } = {}) {
  const w = (2 * Math.PI) / response;
  const zw = damping * w;
  const wd = w * Math.sqrt(Math.max(0, 1 - damping * damping));
  const at = (t) => (damping >= 1
    ? 1 - (1 + (w - velocity) * t) * Math.exp(-w * t)
    : 1 - Math.exp(-zw * t) * (Math.cos(wd * t) + ((zw - velocity) / wd) * Math.sin(wd * t)));
  let duration = 0.1; // settle time emerges from the parameters
  while (duration < 2 && (Math.abs(1 - at(duration)) > 0.002 || Math.abs(1 - at(duration - 0.05)) > 0.002)) duration += 0.01;
  const steps = 32;
  const points = Array.from({ length: steps + 1 }, (_, i) => +at((duration * i) / steps).toFixed(4));
  points[steps] = 1;
  return {
    easing: SUPPORTS_LINEAR_EASING ? `linear(${points.join(', ')})` : 'cubic-bezier(.2, .9, .3, 1)',
    duration: Math.round(duration * 1000),
  };
}

/** Gesture speed (px/s) as a fraction of the remaining distance, per second. */
const relativeVelocity = (v, from, to) => (to === from ? 0 : v / (to - from));

/** Where a flick would come to rest, using scroll-style exponential decay. */
const project = (v, decelerationRate = 0.998) => ((v / 1000) * decelerationRate) / (1 - decelerationRate);

/** Progressive resistance past a boundary instead of a hard stop. */
const rubberband = (overshoot, dimension, c = 0.55) => (overshoot * dimension * c) / (dimension + c * Math.abs(overshoot));

/** Velocity from the last ~100ms of pointer samples, not just the last two. */
function velocityTracker() {
  const samples = [];
  return {
    add(pos) {
      const t = performance.now();
      samples.push({ pos, t });
      while (samples.length > 2 && t - samples[0].t > 100) samples.shift();
    },
    get() {
      if (samples.length < 2) return 0;
      const a = samples[0];
      const b = samples[samples.length - 1];
      if (performance.now() - b.t > 80) return 0; // finger stopped before lifting
      return ((b.pos - a.pos) / Math.max(1, b.t - a.t)) * 1000;
    },
  };
}

function toast(message, kind = 'info') {
  const el = document.createElement('div');
  el.className = `toast toast--${kind}`;
  el.textContent = message;
  $('#toasts').append(el);
  setTimeout(() => {
    el.classList.add('is-leaving');
    setTimeout(() => el.remove(), 300);
  }, 4000);
}

/** Disable a button while an async action runs, and surface errors as toasts. */
async function withBusy(btn, fn) {
  if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }
  try {
    return await fn();
  } catch (err) {
    toast(err.message || 'Something went wrong. Try again.', 'error');
    return undefined;
  } finally {
    if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
  }
}

const ICONS = {
  home: 'M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
  search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5-5',
  plus: 'M12 5v14M5 12h14',
  folder: 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
  bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4',
  box: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
  check: 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
  release: 'M5 12h14M13 6l6 6-6 6',
  link: 'M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1',
  trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
  chart: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
  shield: 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
  menu: 'M4 6h16M4 12h16M4 18h16',
  tag: 'M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9zM7.5 6a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z',
  // Item categories (same 24px grid and stroke as the navigation icons)
  device: 'M7 3h10a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM10.5 18h3',
  idcard: 'M3 6h18v12H3zM8.5 9.5a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 0 0 0-3.5zM5.5 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14 10h4M14 13.5h3',
  bag: 'M9 7V5a3 3 0 0 1 6 0v2M5 9a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2zM9 13h6',
  book: 'M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5zM5 19.5A1.5 1.5 0 0 0 6.5 21H19v-3M9 7h6',
  shirt: 'M9 3L4 5.5l1.5 4L8 8.5V21h8V8.5l2.5 1 1.5-4L15 3c-.5 1.5-1.6 2.3-3 2.3S9.5 4.5 9 3z',
  key: 'M8 11a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM10.8 12.2L20 3M16.5 6.5l2.5 2.5M14 9l2 2',
  bottle: 'M7.5 3h9l-1.4 18H8.9zM8.1 8h7.8',
  watch: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM9 5l.6-3h4.8l.6 3M9 19l.6 3h4.8l.6-3M12 10.5V12l1.2 1',
  umbrella: 'M3 12a9 9 0 0 1 18 0zM12 12v7a2 2 0 0 0 4 0M12 3V2',
};

/** One drawn icon per item category; anything unlisted falls back to the tag. */
const CATEGORY_ICON = {
  Electronics: 'device', 'IDs and cards': 'idcard', Bags: 'bag', 'Books and notes': 'book', Clothing: 'shirt',
  Keys: 'key', 'Tumblers and bottles': 'bottle', Accessories: 'watch', Umbrellas: 'umbrella',
};
const icon = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${ICONS[name]}"/></svg>`;

/* ---------- 2. Mock database ---------- */
const DB = {
  role: [], user: [], item_category: [], campus_location: [],
  item_report: [], verification_question: [], item_photo: [],
  custody_record: [], match_suggestion: [],
  claim: [], claim_answer: [], claim_proof: [],
  retrieval_log: [], notification: [], audit_log: [], offline_sync_log: [],
};

const PK = {
  role: 'role_id', user: 'user_id', item_category: 'category_id', campus_location: 'location_id',
  item_report: 'report_id', verification_question: 'question_id', item_photo: 'photo_id',
  custody_record: 'custody_id', match_suggestion: 'match_id',
  claim: 'claim_id', claim_answer: 'answer_id', claim_proof: 'proof_id',
  retrieval_log: 'retrieval_id', notification: 'notification_id', audit_log: 'audit_id', offline_sync_log: 'sync_id',
};

let SEQ = {};
let auditActor = null;
let seeding = false;

const nextId = (table) => (SEQ[table] = (SEQ[table] || 0) + 1);
const find = (table, id) => DB[table].find((row) => row[PK[table]] === Number(id));
const where = (table, pred) => DB[table].filter(pred);

function insert(table, row) {
  const record = { [PK[table]]: nextId(table), ...row };
  DB[table].push(record);
  if (table !== 'audit_log') auditTrigger(table, record[PK[table]], 'INSERT', null, record);
  return record;
}

function update(table, id, changes) {
  const record = find(table, id);
  if (!record) throw new Error(`Record ${table} #${id} no longer exists.`);
  const before = {};
  Object.keys(changes).forEach((k) => { before[k] = record[k]; });
  Object.assign(record, changes);
  auditTrigger(table, record[PK[table]], 'UPDATE', before, changes);
  return record;
}

/** Keeps images and signatures out of the audit trail. */
function redact(obj) {
  if (!obj) return obj;
  const out = {};
  for (const [k, v] of Object.entries(obj)) {
    out[k] = typeof v === 'string' && v.length > 160 ? '[file data]' : v;
  }
  return out;
}

/** Simulates the AFTER INSERT / AFTER UPDATE triggers that write AUDIT_LOG. */
function auditTrigger(entity, entityId, action, oldValue, newValue) {
  if (seeding) return;
  insert('audit_log', {
    user_id: auditActor,
    entity_name: entity,
    entity_id: entityId,
    action_type: action,
    old_value: oldValue ? JSON.stringify(redact(oldValue)) : null,
    new_value: JSON.stringify(redact(newValue)),
    ip_address: '10.10.0.24',
    action_timestamp: nowIso(),
  });
}

const ROLE = {
  STUDENT: 'Student', STAFF: 'Faculty/Staff', CUSTODIAN: 'Custodian', GUARD: 'Security Guard', ADMIN: 'Administrator',
};

/** The one permission table: action -> roles allowed. Every api method checks it first. */
const CAN = {
  reportLost: [ROLE.STUDENT, ROLE.STAFF],
  logFound: [ROLE.STUDENT, ROLE.STAFF, ROLE.CUSTODIAN, ROLE.GUARD, ROLE.ADMIN],
  claim: [ROLE.STUDENT, ROLE.STAFF],
  myItems: [ROLE.STUDENT, ROLE.STAFF],
  officeWork: [ROLE.CUSTODIAN, ROLE.GUARD, ROLE.ADMIN],
  seePrivate: [ROLE.CUSTODIAN, ROLE.ADMIN],
  reviewClaims: [ROLE.CUSTODIAN, ROLE.ADMIN],
  reviewMatches: [ROLE.CUSTODIAN, ROLE.ADMIN],
  viewDisposal: [ROLE.CUSTODIAN, ROLE.ADMIN],
  approveDisposal: [ROLE.CUSTODIAN],
  auditLog: [ROLE.ADMIN],
};
const can = (action, roleName = Session.role) => !!CAN[action]?.includes(roleName);

/** Retention period per category (the 60 / 90 / 180 day lifecycle). */
const RETENTION_DAYS = { Electronics: 180, 'IDs and cards': 180, Keys: 180, Clothing: 60, 'Tumblers and bottles': 60, Umbrellas: 60 };
const retentionFor = (categoryId) => RETENTION_DAYS[find('item_category', categoryId)?.category_name] ?? 90;

const ITEM_STATUS = {
  open: 'Still looking',
  pending_surrender: 'Awaiting turnover',
  in_custody: 'In custody',
  claim_pending: 'Claim in review',
  awaiting_release: 'Ready for pickup',
  returned: 'Returned',
  resolved: 'Resolved',
  disposed: 'Disposed',
};
const CLAIM_STATUS = { pending: 'Being checked', approved: 'Ready for pickup', rejected: 'Not approved', released: 'Picked up' };
const DISPOSAL_STATUS = { retained: 'Retained', pending_disposal: 'Awaiting 2nd approval', disposed: 'Disposed', released: 'Released to owner' };

/* ---------- 3. Reference data ----------
   Lookup rows the app needs to work. Keep these in the same order as the
   INSERTs in database/schema.sql so the IDs match. */
function seedReferenceData() {
  [
    [ROLE.STUDENT, 'Can report, search, and claim items.'],
    [ROLE.STAFF, 'Can report, search, and claim items.'],
    [ROLE.CUSTODIAN, 'Manages custody, reviews claims, approves disposal.'],
    [ROLE.GUARD, 'Receives turnovers and releases items.'],
    [ROLE.ADMIN, 'Full access, including the activity log.'],
  ].forEach(([role_name, description]) => insert('role', { role_name, description }));

  ['Electronics', 'IDs and cards', 'Bags', 'Books and notes', 'Clothing', 'Keys', 'Tumblers and bottles', 'Accessories', 'Umbrellas', 'Others']
    .forEach((category_name) => insert('item_category', { category_name, description: '' }));

  ['Bautista Building', 'New Academic Building', 'Belmonte Building', 'Open Grounds (OG)', 'Admin Building', 'Korphil Building']
    .forEach((building_name) => insert('campus_location', {
      building_name, location_type: building_name.startsWith('Open') ? 'open area' : 'building',
    }));
}

/** Resets the in-memory database. The testing build also loads js/demo-data.js. */
function loadData() {
  seeding = true;
  Object.keys(DB).forEach((k) => { DB[k] = []; });
  SEQ = {};
  seedReferenceData();
  if (typeof seedDemoData === 'function') seedDemoData(); // testing build only
  seeding = false;
}

/* ---------- 4. Data layer ---------- */
const Net = { simulatedOffline: false };
const isOffline = () => !navigator.onLine || Net.simulatedOffline;

/**
 * Every write runs here. It mimics a server transaction:
 * network delay, then COMMIT on success or ROLLBACK on error.
 * The UI refreshes only after this resolves.
 */
async function transaction(procedure) {
  if (isOffline()) throw new Error('No connection to the database server. Reconnect and try again.');
  await sleep(200 + Math.random() * 250);
  const snapshot = structuredClone(DB);
  const seqSnapshot = { ...SEQ };
  auditActor = Session.user?.user_id ?? null;
  try {
    return procedure(auditActor);
  } catch (err) {
    Object.keys(snapshot).forEach((k) => { DB[k] = snapshot[k]; }); // ROLLBACK
    SEQ = seqSnapshot;
    throw err;
  } finally {
    auditActor = null;
  }
}

async function read(fn) {
  await sleep(60);
  return fn();
}

function roleOf(userId) {
  const user = find('user', userId);
  return user ? find('role', user.role_id).role_name : null;
}

const DENIED = "Your account doesn't have permission to do that.";

function requireCan(actorId, action) {
  if (!can(action, roleOf(actorId))) throw new Error(DENIED);
  return find('user', actorId);
}

/** Personal reads (activity, inbox) are for the signed-in user's own rows only. */
function requireSelf(userId) {
  if (userId !== Session.user?.user_id) throw new Error(DENIED);
}

/** A read() that first checks the signed-in user may do `action`. */
const guarded = (action, fn) => read(() => {
  requireCan(Session.user?.user_id, action);
  return fn();
});

const fullName = (userId) => {
  const user = find('user', userId);
  return user ? `${user.first_name} ${user.last_name}` : '—';
};

function notify(userId, notif_type, message, extra = {}) {
  insert('notification', {
    user_id: userId, report_id: null, claim_id: null, notif_type,
    channel: 'in_app', message, is_read: false, date_sent: nowIso(), ...extra,
  });
}

function notifyRoles(roles, notif_type, message, extra) {
  DB.user
    .filter((u) => roles.includes(find('role', u.role_id).role_name) && u.account_status === 'active')
    .forEach((u) => notify(u.user_id, notif_type, message, extra));
}

/** Joined read model for one report. What is private depends on the viewer's role. */
function reportView(r, viewerId = Session.user?.user_id) {
  const role = roleOf(viewerId);
  const seesPrivate = can('seePrivate', role) || (r.reporter_id === viewerId && can('myItems', role));
  const isOffice = can('officeWork', role);
  const location = find('campus_location', r.location_id);
  const custody = DB.custody_record.find((c) => c.report_id === r.report_id) || null;
  const view = {
    ...r,
    ref: refCode(r),
    category: find('item_category', r.category_id)?.category_name ?? '—',
    building: location?.building_name ?? '—',
    location: [location?.building_name ?? '—', r.location_details].filter(Boolean).join(', '),
    photos: where('item_photo', (p) => p.report_id === r.report_id),
    questions: where('verification_question', (q) => q.report_id === r.report_id)
      .map(({ question_id, question_text, is_required, expected_answer }) => (seesPrivate
        ? { question_id, question_text, is_required, expected_answer }
        : { question_id, question_text, is_required })),
    custody: isOffice ? custody : null,
    reporter: isOffice ? fullName(r.reporter_id) : null,
  };
  if (!seesPrivate) delete view.distinguishing_marks; // private: used for verification only
  if (!isOffice && r.reporter_id !== viewerId) delete view.reporter_id;
  return view;
}

/**
 * Found items that may be one of this user's open lost reports: suggested by
 * sp_generate_matches or confirmed by the office, and still at the office.
 */
function userMatches(userId) {
  return DB.match_suggestion
    .filter((m) => ['suggested', 'confirmed'].includes(m.match_status))
    .map((m) => ({ m, lost: find('item_report', m.lost_report_id), found: find('item_report', m.found_report_id) }))
    .filter(({ lost, found }) => lost?.reporter_id === userId && lost.item_status === 'open'
      && found && !found.is_archived && ['in_custody', 'claim_pending'].includes(found.item_status))
    .sort((a, b) => (b.m.match_status === 'confirmed') - (a.m.match_status === 'confirmed') || b.m.match_score - a.m.match_score)
    .map(({ m, lost, found }) => ({ confirmed: m.match_status === 'confirmed', lost: reportView(lost), found: reportView(found) }));
}

/** This user's live claim on an item (being checked or ready for pickup), if any. */
const activeClaimOn = (reportId, userId) => DB.claim
  .find((c) => c.report_id === reportId && c.claimant_id === userId && ['pending', 'approved'].includes(c.claim_status)) || null;

/** sp_generate_matches: scores a report against open reports of the opposite type. */
function spGenerateMatches(report) {
  const opposite = report.report_type === 'lost' ? 'found' : 'lost';
  const active = ['open', 'pending_surrender', 'in_custody'];
  const mine = words(`${report.item_name} ${report.item_description}`);

  where('item_report', (o) => o.report_type === opposite && active.includes(o.item_status) && !o.is_archived)
    .forEach((other) => {
      const theirs = words(`${other.item_name} ${other.item_description}`);
      const shared = [...mine].filter((w) => theirs.has(w)).length;
      const union = new Set([...mine, ...theirs]).size || 1;
      const score = 0.4 * (report.category_id === other.category_id)
        + 0.2 * (report.location_id === other.location_id)
        + 0.4 * (shared / union);
      if (score < 0.5) return;

      const lost = report.report_type === 'lost' ? report : other;
      const found = report.report_type === 'lost' ? other : report;
      const exists = DB.match_suggestion.some((m) => m.lost_report_id === lost.report_id && m.found_report_id === found.report_id);
      if (exists) return;

      insert('match_suggestion', {
        lost_report_id: lost.report_id, found_report_id: found.report_id,
        match_score: Math.round(score * 100) / 100, match_status: 'suggested', generated_at: nowIso(),
      });
    });
}

/**
 * Shared report validation. The form runs it before submitting or saving
 * offline, and the server procedure runs it again (never trust the client).
 */
function validateReport(p) {
  if (!['lost', 'found'].includes(p.report_type)) throw new Error('Choose whether the item was lost or found.');
  if (String(p.item_name ?? '').trim().length < 3) throw new Error('Add the item name (at least 3 characters).');
  if (!find('item_category', p.category_id)) throw new Error('Choose a category.');
  if (!find('campus_location', p.location_id)) throw new Error('Choose a building.');
  if (String(p.location_details ?? '').trim().length > 200) throw new Error('Keep the exact spot under 200 characters.');
  if (p.report_type === 'found' && String(p.location_details ?? '').trim().length < 3) throw new Error('Say where exactly you found it.');
  if (!p.date_occurred) throw new Error('Add the date.');
  if (new Date(p.date_occurred) > new Date()) throw new Error("The date can't be in the future.");
  const questions = (p.questions || []).filter((q) => q.question_text?.trim() && q.expected_answer?.trim());
  if (p.report_type === 'found' && questions.length === 0) throw new Error('Add at least one verification question for a found item.');
  return questions;
}

function procFileReport(actor, p) {
  const questions = validateReport(p);
  const name = String(p.item_name).trim();
  const description = String(p.item_description ?? '').trim();

  const report = insert('item_report', {
    reporter_id: actor,
    category_id: Number(p.category_id),
    location_id: Number(p.location_id),
    location_details: String(p.location_details ?? '').trim().slice(0, 200),
    report_type: p.report_type,
    item_name: name.slice(0, 120),
    item_description: description.slice(0, 1000),
    distinguishing_marks: String(p.distinguishing_marks ?? '').trim().slice(0, 500),
    date_occurred: new Date(p.date_occurred).toISOString(),
    date_reported: nowIso(),
    item_status: p.report_type === 'lost' ? 'open' : 'pending_surrender',
    is_archived: false,
  });

  (p.photos || []).slice(0, 3).forEach((ph) => {
    // Real server: save to /uploads/items/ and store the path.
    if (safeImg(ph.dataUrl)) insert('item_photo', { report_id: report.report_id, file_path: ph.dataUrl, uploaded_at: nowIso() });
  });

  questions.slice(0, 3).forEach((q) => insert('verification_question', {
    report_id: report.report_id,
    question_text: q.question_text.trim().slice(0, 200),
    expected_answer: q.expected_answer.trim().slice(0, 120),
    is_required: true,
  }));

  if (report.report_type === 'found') {
    notifyRoles([ROLE.CUSTODIAN, ROLE.GUARD], 'turnover', `A found "${report.item_name}" was reported. Expect a turnover.`, { report_id: report.report_id });
  }

  const before = DB.match_suggestion.length;
  spGenerateMatches(report);
  DB.match_suggestion.slice(before).forEach((m) => {
    const lost = find('item_report', m.lost_report_id);
    notify(lost.reporter_id, 'match', `A found item may match your lost "${lost.item_name}". Open Browse found items to take a look.`, { report_id: m.found_report_id });
  });

  return report;
}

const api = {
  /*
   * Auth: Microsoft sign-in (Microsoft Entra ID) is simulated here.
   * Real flow: redirect with MSAL, then the server validates the ID token and
   * checks the QCU tenant ID (tid claim), not just the email domain.
   * Roles come from the USER table, so students and faculty use the same button.
   */
  signIn(email) {
    const clean = normalize(email);
    const [local, domain] = clean.split('@');
    if (!/^[a-z0-9._%+-]+$/.test(local || '') || domain !== CONFIG.allowedDomain) {
      return Promise.reject(new Error('Use your @qcu.edu.ph Microsoft account.'));
    }
    return transaction(() => {
      let user = DB.user.find((u) => u.institutional_email === clean);
      if (!user) {
        const parts = local.split(/[._]/);
        const cap = (s) => (s ? s[0].toUpperCase() + s.slice(1) : '');
        const startingRole = Object.entries(CONFIG.startingRoles).find(([e]) => normalize(e) === clean)?.[1];
        const role = DB.role.find((r) => r.role_name === startingRole) || DB.role.find((r) => r.role_name === ROLE.STUDENT);
        user = insert('user', {
          role_id: role.role_id, institutional_email: clean, school_id_no: '', last_name: cap(parts[1] || ''), first_name: cap(parts[0]),
          department: '', contact_no: '', account_status: 'active', date_registered: nowIso(),
        });
      }
      if (user.account_status !== 'active') throw new Error('This account is suspended. Contact the MIS Office.');
      return user;
    });
  },

  lookups: () => read(() => ({ categories: DB.item_category, locations: DB.campus_location })),

  catalog: ({ q = '', category = '', location = '' } = {}) => read(() => {
    const term = normalize(q);
    return DB.item_report
      .filter((r) => r.report_type === 'found' && !r.is_archived && ['in_custody', 'claim_pending', 'pending_surrender'].includes(r.item_status))
      .filter((r) => !category || r.category_id === Number(category))
      .filter((r) => !location || r.location_id === Number(location))
      .filter((r) => !term || normalize(`${r.item_name} ${r.item_description} ${r.location_details ?? ''}`).includes(term))
      .sort((a, b) => b.date_reported.localeCompare(a.date_reported))
      .map((r) => reportView(r));
  }),

  item: (id) => read(() => {
    const r = find('item_report', id);
    if (!r) throw new Error('That item no longer exists.');
    if (r.report_type === 'lost' && !can('officeWork') && r.reporter_id !== Session.user?.user_id) throw new Error(DENIED);
    return reportView(r);
  }),

  fileReport: (payload) => transaction((actor) => {
    requireCan(actor, payload.report_type === 'lost' ? 'reportLost' : 'logFound');
    return procFileReport(actor, payload);
  }),

  /** Flushes one buffered report and logs it in OFFLINE_SYNC_LOG, atomically. */
  syncBuffered: (item) => transaction((actor) => {
    requireCan(actor, item.payload.report_type === 'lost' ? 'reportLost' : 'logFound');
    const report = procFileReport(actor, item.payload);
    insert('offline_sync_log', {
      user_id: actor, device_id: item.device_id,
      payload: JSON.stringify(redact({ ...item.payload, photos: `${item.payload.photos?.length || 0} photo(s)`, questions: undefined })),
      sync_status: 'synced', queued_at: item.queued_at, synced_at: nowIso(),
    });
    return report;
  }),

  myActivity: (userId) => read(() => {
    requireSelf(userId);
    return {
      reports: where('item_report', (r) => r.reporter_id === userId)
        .sort((a, b) => b.date_reported.localeCompare(a.date_reported))
        .map((r) => reportView(r)),
      claims: where('claim', (c) => c.claimant_id === userId)
        .sort((a, b) => b.date_filed.localeCompare(a.date_filed))
        .map((c) => ({ ...c, item: reportView(find('item_report', c.report_id)) })),
      matches: userMatches(userId),
    };
  }),

  fileClaim: (reportId, { answers, statement, proofs }) => transaction((actor) => {
    requireCan(actor, 'claim');
    const report = find('item_report', reportId);
    if (!report || report.report_type !== 'found') throw new Error('That item no longer exists.');
    if (!['in_custody', 'claim_pending'].includes(report.item_status)) throw new Error('This item is not open for claims yet.');
    if (report.reporter_id === actor) throw new Error("You can't claim an item you turned in.");
    if (DB.claim.some((c) => c.report_id === report.report_id && c.claimant_id === actor && c.claim_status === 'pending')) {
      throw new Error('You already have a claim in review for this item.');
    }
    const text = String(statement ?? '').trim();
    if (text.length < 30) throw new Error('Describe why the item is yours (at least 30 characters).');

    const questions = where('verification_question', (q) => q.report_id === report.report_id);
    questions.forEach((q) => {
      if (q.is_required && !String(answers[q.question_id] ?? '').trim()) throw new Error(`Answer: "${q.question_text}"`);
    });

    const claim = insert('claim', {
      report_id: report.report_id, claimant_id: actor, date_filed: nowIso(), claim_status: 'pending',
      ownership_statement: text.slice(0, 1500), reviewed_by: null, date_reviewed: null, admin_remarks: null,
    });

    const answerKey = (v) => normalize(v).replace(/[^a-z0-9]/g, ''); // "K.M." matches "KM"
    questions.forEach((q) => {
      const given = answerKey(answers[q.question_id]);
      const expected = answerKey(q.expected_answer);
      insert('claim_answer', {
        claim_id: claim.claim_id, question_id: q.question_id,
        submitted_answer: String(answers[q.question_id] ?? '').trim().slice(0, 120),
        is_correct: given === expected || (given.length >= 3 && (given.includes(expected) || expected.includes(given))),
      });
    });

    (proofs || []).slice(0, 3).forEach((p) => {
      if (safeImg(p.dataUrl)) insert('claim_proof', { claim_id: claim.claim_id, proof_type: 'photo', file_path: p.dataUrl, uploaded_at: nowIso() });
    });

    if (report.item_status === 'in_custody') update('item_report', report.report_id, { item_status: 'claim_pending' });
    notify(actor, 'claim', `Your claim for "${report.item_name}" was received and is in review.`, { claim_id: claim.claim_id });
    notifyRoles(CAN.reviewClaims, 'claim', `New claim to review: "${report.item_name}".`, { claim_id: claim.claim_id });
    return claim;
  }),

  notifications: (userId) => read(() => {
    requireSelf(userId);
    return where('notification', (n) => n.user_id === userId).sort((a, b) => b.date_sent.localeCompare(a.date_sent));
  }),

  unreadCount: (userId) => {
    requireSelf(userId);
    return DB.notification.filter((n) => n.user_id === userId && !n.is_read).length;
  },

  markRead: (ids) => transaction((actor) => {
    ids.forEach((id) => {
      const n = find('notification', id);
      if (n && n.user_id === actor && !n.is_read) update('notification', id, { is_read: true });
    });
  }),

  /* ----- Console ----- */
  consoleCounts: () => guarded('officeWork', () => ({
    turnovers: DB.item_report.filter((r) => r.item_status === 'pending_surrender').length,
    claims: DB.claim.filter((c) => c.claim_status === 'pending').length,
    releases: DB.claim.filter((c) => c.claim_status === 'approved').length,
    matches: DB.match_suggestion.filter((m) => m.match_status === 'suggested').length,
    disposals: DB.custody_record.filter((c) => ['retained', 'pending_disposal'].includes(c.disposal_status) && daysUntil(c.retention_deadline) < 0).length,
  })),

  turnoverQueue: () => guarded('officeWork', () => where('item_report', (r) => r.item_status === 'pending_surrender').map((r) => reportView(r))),

  registry: () => guarded('officeWork', () => DB.custody_record
    .map((c) => ({ ...c, item: reportView(find('item_report', c.report_id)), receiver: fullName(c.received_by) }))
    .sort((a, b) => b.date_deposited.localeCompare(a.date_deposited))),

  receiveItem: (reportId) => transaction((actor) => {
    requireCan(actor, 'officeWork');
    const report = find('item_report', reportId);
    if (!report || report.item_status !== 'pending_surrender') throw new Error('This item was already received.');

    const deposited = nowIso();
    insert('custody_record', {
      report_id: report.report_id, received_by: actor, storage_location: CONFIG.office.storage, date_deposited: deposited,
      retention_deadline: addDays(deposited, retentionFor(report.category_id)),
      disposal_status: 'retained', approved_by_one: null, approved_by_two: null, date_disposed: null,
    });
    update('item_report', report.report_id, { item_status: 'in_custody' });
    notify(report.reporter_id, 'turnover', `Thanks for turning in "${report.item_name}". It's now listed for its owner to claim.`, { report_id: report.report_id });
  }),

  pendingClaims: () => guarded('reviewClaims', () => where('claim', (c) => c.claim_status === 'pending')
    .sort((a, b) => a.date_filed.localeCompare(b.date_filed))
    .map((c) => ({
      ...c,
      claimant: find('user', c.claimant_id),
      item: reportView(find('item_report', c.report_id)),
      answers: where('claim_answer', (a) => a.claim_id === c.claim_id)
        .map((a) => ({ ...a, question: find('verification_question', a.question_id) })),
      proofs: where('claim_proof', (p) => p.claim_id === c.claim_id),
      competing: DB.claim.filter((o) => o.report_id === c.report_id && o.claim_id !== c.claim_id && o.claim_status === 'pending').length,
    }))),

  reviewClaim: (claimId, decision, remarks) => transaction((actor) => {
    requireCan(actor, 'reviewClaims');
    const claim = find('claim', claimId);
    if (!claim || claim.claim_status !== 'pending') throw new Error('This claim was already reviewed.');
    if (claim.claimant_id === actor) throw new Error("You can't review your own claim.");
    if (!['approved', 'rejected'].includes(decision)) throw new Error('Choose approve or reject.');
    const note = String(remarks ?? '').trim();
    if (decision === 'rejected' && note.length < 5) throw new Error('Add a reason so the claimant knows why.');
    const report = find('item_report', claim.report_id);

    update('claim', claim.claim_id, { claim_status: decision, reviewed_by: actor, date_reviewed: nowIso(), admin_remarks: note.slice(0, 500) || null });

    if (decision === 'approved') {
      update('item_report', report.report_id, { item_status: 'awaiting_release' });
      where('claim', (c) => c.report_id === report.report_id && c.claim_status === 'pending').forEach((other) => {
        update('claim', other.claim_id, { claim_status: 'rejected', reviewed_by: actor, date_reviewed: nowIso(), admin_remarks: 'Another claim for this item was approved.' });
        notify(other.claimant_id, 'claim', `Your claim for "${report.item_name}" was not approved.`, { claim_id: other.claim_id, channel: 'email' });
      });
      notify(claim.claimant_id, 'claim', `Your claim for "${report.item_name}" was approved. Pick it up from ${CONFIG.office.pickup}. Bring your school ID.`, { claim_id: claim.claim_id, channel: 'email' });
    } else {
      const stillPending = DB.claim.some((c) => c.report_id === report.report_id && c.claim_status === 'pending');
      if (!stillPending) update('item_report', report.report_id, { item_status: 'in_custody' });
      notify(claim.claimant_id, 'claim', `Your claim for "${report.item_name}" was not approved. Reason: ${note}`, { claim_id: claim.claim_id, channel: 'email' });
    }
  }),

  releaseQueue: () => guarded('officeWork', () => ({
    ready: where('claim', (c) => c.claim_status === 'approved').map((c) => ({
      ...c,
      claimant: find('user', c.claimant_id),
      item: reportView(find('item_report', c.report_id)),
    })),
    history: [...DB.retrieval_log]
      .sort((a, b) => b.date_released.localeCompare(a.date_released))
      .map((l) => ({ ...l, releaser: fullName(l.released_by), item: reportView(find('item_report', find('claim', l.claim_id).report_id)) })),
  })),

  releaseItem: (claimId, form) => transaction((actor) => {
    requireCan(actor, 'officeWork');
    const claim = find('claim', claimId);
    if (!claim || claim.claim_status !== 'approved') throw new Error('This claim is not ready for release.');
    if (claim.claimant_id === actor) throw new Error("You can't release an item to yourself.");
    const name = String(form.full_name ?? '').trim();
    const age = Number(form.age);
    if (name.length < 3) throw new Error("Enter the claimant's full name.");
    if (!Number.isInteger(age) || age < 10 || age > 100) throw new Error('Enter a valid age.');
    if (!String(form.school_id ?? '').trim()) throw new Error('Enter the school ID number you checked.');
    if (!form.id_checked) throw new Error('Confirm that you checked the ID in person.');
    if (!safeImg(form.signature)) throw new Error('The claimant needs to sign before release.');

    insert('retrieval_log', {
      claim_id: claim.claim_id, released_by: actor, claimant_full_name: name.slice(0, 120), claimant_age: age,
      claimant_school_id: String(form.school_id).trim().slice(0, 30),
      digital_signature: form.signature, // Real server: save SVG/PNG to /uploads/signatures/
      date_released: nowIso(),
    });
    update('claim', claim.claim_id, { claim_status: 'released' });
    update('item_report', claim.report_id, { item_status: 'returned' });

    const custody = DB.custody_record.find((c) => c.report_id === claim.report_id);
    if (custody) update('custody_record', custody.custody_id, { disposal_status: 'released' });

    DB.match_suggestion
      .filter((m) => m.found_report_id === claim.report_id && m.match_status !== 'dismissed')
      .forEach((m) => {
        const lost = find('item_report', m.lost_report_id);
        if (lost.reporter_id === claim.claimant_id && lost.item_status === 'open') update('item_report', lost.report_id, { item_status: 'resolved' });
      });

    const report = find('item_report', claim.report_id);
    notify(claim.claimant_id, 'release', `You picked up "${report.item_name}". This case is now closed.`, { claim_id: claim.claim_id });
  }),

  matches: () => guarded('reviewMatches', () => DB.match_suggestion
    .map((m) => ({
      ...m,
      lost: reportView(find('item_report', m.lost_report_id)),
      found: reportView(find('item_report', m.found_report_id)),
    }))
    .sort((a, b) => (a.match_status === 'suggested' ? -1 : 1) - (b.match_status === 'suggested' ? -1 : 1) || b.match_score - a.match_score)),

  setMatch: (matchId, status) => transaction((actor) => {
    requireCan(actor, 'reviewMatches');
    if (!['confirmed', 'dismissed'].includes(status)) throw new Error('Choose same item or not a match.');
    const m = find('match_suggestion', matchId);
    if (!m || m.match_status !== 'suggested') throw new Error('This suggestion was already handled.');
    update('match_suggestion', m.match_id, { match_status: status });
    if (status === 'confirmed') {
      const lost = find('item_report', m.lost_report_id);
      const found = find('item_report', m.found_report_id);
      notify(lost.reporter_id, 'match', `We think we have your "${lost.item_name}". Find ${refCode(found)} in Browse found items and file a claim.`, { report_id: found.report_id });
    }
  }),

  disposalQueue: () => guarded('viewDisposal', () => DB.custody_record
    .filter((c) => ['retained', 'pending_disposal'].includes(c.disposal_status))
    .map((c) => ({
      ...c,
      item: reportView(find('item_report', c.report_id)),
      daysLeft: daysUntil(c.retention_deadline),
      approverOne: c.approved_by_one ? fullName(c.approved_by_one) : null,
      approvedByMe: c.approved_by_one === Session.user?.user_id,
    }))
    .sort((a, b) => a.daysLeft - b.daysLeft)),

  /** sp_dual_approval_disposal: two different custodians must sign off. */
  approveDisposal: (custodyId) => transaction((actor) => {
    requireCan(actor, 'approveDisposal');
    const c = find('custody_record', custodyId);
    if (!c || !['retained', 'pending_disposal'].includes(c.disposal_status)) throw new Error('This item is no longer in storage.');
    if (daysUntil(c.retention_deadline) >= 0) throw new Error(`The retention period ends on ${fmtDate(c.retention_deadline)}.`);
    const report = find('item_report', c.report_id);
    if (['claim_pending', 'awaiting_release'].includes(report.item_status)) throw new Error('This item has an open claim. Resolve it first.');

    if (!c.approved_by_one) {
      update('custody_record', c.custody_id, { approved_by_one: actor, disposal_status: 'pending_disposal' });
      return 'first';
    }
    if (c.approved_by_one === actor) throw new Error('A different custodian must give the second approval.');
    update('custody_record', c.custody_id, { approved_by_two: actor, disposal_status: 'disposed', date_disposed: nowIso() });
    update('item_report', report.report_id, { item_status: 'disposed', is_archived: true });
    return 'final';
  }),

  hotspots: () => guarded('officeWork', () => {
    const byLocation = DB.campus_location.map((l) => ({
      label: l.building_name,
      lost: DB.item_report.filter((r) => r.location_id === l.location_id && r.report_type === 'lost').length,
      found: DB.item_report.filter((r) => r.location_id === l.location_id && r.report_type === 'found').length,
    })).sort((a, b) => (b.lost + b.found) - (a.lost + a.found));
    const byCategory = DB.item_category.map((c) => ({
      label: c.category_name,
      count: DB.item_report.filter((r) => r.category_id === c.category_id).length,
    })).filter((c) => c.count > 0).sort((a, b) => b.count - a.count);
    const closed = DB.item_report.filter((r) => r.report_type === 'found' && r.item_status === 'returned').length;
    const totalFound = DB.item_report.filter((r) => r.report_type === 'found').length;
    return { byLocation, byCategory, closed, totalFound };
  }),

  auditLog: (entity = '') => guarded('auditLog', () => {
    return DB.audit_log
      .filter((a) => !entity || a.entity_name === entity)
      .sort((a, b) => b.audit_id - a.audit_id)
      .map((a) => ({ ...a, actor: a.user_id ? fullName(a.user_id) : 'System' }));
  }),

  syncLog: () => guarded('auditLog', () => [...DB.offline_sync_log].reverse()),
};

/* ---------- 5. Offline intake buffer (IndexedDB) ---------- */
const IntakeBuffer = {
  db: null,
  memory: [], // fallback when IndexedDB is unavailable

  open() {
    if (this.db) return Promise.resolve(this.db);
    if (!('indexedDB' in window)) return Promise.resolve(null);
    return new Promise((resolve) => {
      const req = indexedDB.open('ifind-offline', 1);
      req.onupgradeneeded = () => req.result.createObjectStore('intake', { keyPath: 'uuid' });
      req.onsuccess = () => { this.db = req.result; resolve(this.db); };
      req.onerror = () => resolve(null);
    });
  },

  async run(mode, action) {
    const db = await this.open();
    if (!db) return action(null);
    return new Promise((resolve, reject) => {
      const tx = db.transaction('intake', mode);
      const request = action(tx.objectStore('intake'));
      tx.oncomplete = () => resolve(request?.result);
      tx.onerror = () => reject(tx.error);
    });
  },

  put(item) {
    return this.run('readwrite', (store) => (store ? store.put(item) : this.memory.push(item)));
  },
  async all() {
    const rows = await this.run('readonly', (store) => (store ? store.getAll() : null));
    return rows ?? [...this.memory];
  },
  remove(key) {
    return this.run('readwrite', (store) => {
      if (store) return store.delete(key);
      this.memory = this.memory.filter((m) => m.uuid !== key);
      return null;
    });
  },
};

function deviceId() {
  try {
    let id = localStorage.getItem('ifind-device-id');
    if (!id) { id = uuid(); localStorage.setItem('ifind-device-id', id); }
    return id;
  } catch {
    return 'unknown-device';
  }
}

let syncing = false;
async function syncBuffer({ quiet = false } = {}) {
  if (syncing || isOffline() || !Session.user) return;
  syncing = true;
  try {
    const queued = (await IntakeBuffer.all()).filter((i) => i.user_id === Session.user.user_id);
    let sent = 0;
    for (const item of queued) {
      try {
        await api.syncBuffered(item);
        await IntakeBuffer.remove(item.uuid);
        sent += 1;
      } catch (err) {
        toast(`"${item.payload.item_name}" couldn't be submitted: ${err.message}`, 'error');
      }
    }
    if (sent) {
      toast(`${sent} saved report${sent > 1 ? 's' : ''} sent.`, 'success');
      refresh();
    } else if (!quiet && !queued.length) {
      toast('Nothing to send.');
    }
  } finally {
    syncing = false;
  }
}

function updateConnectionUi() {
  const offline = isOffline();
  const pill = $('#conn-pill');
  pill.textContent = offline ? 'Offline' : 'Online';
  pill.className = `pill ${offline ? 'pill--offline' : 'pill--online'}`;
  $('#offline-banner').hidden = !offline;
  $('#app').classList.toggle('is-offline', offline);
}

/* ---------- 6. Session, navigation and routing ---------- */
const Session = {
  user: null,
  get role() { return this.user ? find('role', this.user.role_id).role_name : null; },
  get isConsole() { return can('officeWork'); },
  save() { try { sessionStorage.setItem('ifind-user', String(this.user?.user_id ?? '')); } catch { /* ignore */ } },
  restore() {
    try {
      const id = Number(sessionStorage.getItem('ifind-user'));
      this.user = id ? find('user', id) || null : null;
    } catch { this.user = null; }
  },
};

const ROUTES = {
  home:     { title: 'Home', icon: 'home', group: 'main', render: viewHome },
  catalog:  { title: 'Browse found items', label: 'Browse found items', tabLabel: 'Browse', icon: 'search', group: 'main', render: viewCatalog },
  report:   { title: 'Report an item', label: 'Report', officeTitle: 'Log a found item', officeLabel: 'Log found item', officeTabLabel: 'Log found', icon: 'plus', group: 'main', render: viewReport },
  mine:     { title: 'My items', icon: 'folder', group: 'main', need: 'myItems', render: viewMine },
  inbox:    { title: 'Inbox', icon: 'bell', group: 'main', render: viewInbox, count: 'unread' },
  registry: { title: 'Storage', icon: 'box', group: 'console', need: 'officeWork', render: viewRegistry, count: 'turnovers' },
  claims:   { title: 'Claims to review', label: 'Claims', icon: 'check', group: 'console', need: 'reviewClaims', render: viewClaims, count: 'claims' },
  release:  { title: 'Pickups', icon: 'release', group: 'console', need: 'officeWork', render: viewRelease, count: 'releases' },
  matches:  { title: 'Possible matches', label: 'Matches', icon: 'link', group: 'console', need: 'reviewMatches', render: viewMatches, count: 'matches' },
  disposal: { title: 'Disposal', icon: 'trash', group: 'console', need: 'viewDisposal', render: viewDisposal, count: 'disposals' },
  hotspots: { title: 'Stats', icon: 'chart', group: 'console', need: 'officeWork', render: viewHotspots },
  audit:    { title: 'Activity log', icon: 'shield', group: 'console', need: 'auditLog', render: viewAudit },
};

const OFFICE_TABS = { [ROLE.GUARD]: ['home', 'report', 'registry', 'release'], default: ['home', 'registry', 'claims', 'release'] };
const canSee = (route) => !route.need || can(route.need);
// Office accounts can't report lost items, so the report page reads as "Log a found item" for them
const officeView = (r) => !can('reportLost') && r.officeTitle;
const titleOf = (r) => (officeView(r) ? r.officeTitle : r.title);
const labelOf = (r) => (officeView(r) ? r.officeLabel : r.label ?? r.title);
const tabLabelOf = (r) => (officeView(r) ? r.officeTabLabel : r.tabLabel ?? r.label ?? r.title);
const go = (path) => { location.hash = `#/${path}`; };

function parseHash() {
  const [path, query] = location.hash.replace(/^#\/?/, '').split('?');
  return { name: path || 'home', params: Object.fromEntries(new URLSearchParams(query || '')) };
}

async function renderNav() {
  const counts = Session.isConsole ? await api.consoleCounts() : {};
  counts.unread = api.unreadCount(Session.user.user_id);
  const current = parseHash().name;
  const badge = (r) => {
    const n = r.count ? counts[r.count] : 0;
    return n ? `<span class="nav__badge">${n > 9 ? '9+' : n}</span>` : '';
  };
  const link = (key, r) => `<a class="nav__link" href="#/${key}" ${key === current ? 'aria-current="page"' : ''}>
      ${icon(r.icon)}<span>${esc(labelOf(r))}</span>${badge(r)}</a>`;
  const tab = (k, r) => `
    <a href="#/${k}" ${k === current ? 'aria-current="page"' : ''}>${icon(r.icon)}<span>${esc(tabLabelOf(r))}</span>${badge(r)}</a>`;

  const entries = Object.entries(ROUTES).filter(([, r]) => canSee(r));
  const main = entries.filter(([, r]) => r.group === 'main');
  const office = entries.filter(([, r]) => r.group === 'console');
  $('#nav').innerHTML = main.map(([k, r]) => link(k, r)).join('')
    + (office.length ? `<p class="nav__group">Office</p>${office.map(([k, r]) => link(k, r)).join('')}` : '');

  // Mobile bottom tabs: everyday pages for the public, the office's own four plus "More" for staff
  $('#tabbar').innerHTML = Session.isConsole
    ? (OFFICE_TABS[Session.role] ?? OFFICE_TABS.default).filter((k) => canSee(ROUTES[k])).map((k) => tab(k, ROUTES[k])).join('')
      + `<button type="button" data-action="open-menu" aria-controls="sidebar">${icon('menu')}<span>More</span></button>`
    : main.map(([k, r]) => tab(k, r)).join('');

  const bell = $('#bell-count');
  bell.hidden = counts.unread === 0;
  bell.textContent = counts.unread > 9 ? '9+' : String(counts.unread);
  // The link's label replaces its content for screen readers, so the count has to live in the label
  $('#bell').setAttribute('aria-label', counts.unread
    ? `Notifications, ${counts.unread} unread`
    : 'Notifications, none unread');
}

let renderToken = 0;
async function render() {
  if (!Session.user) return showLogin();
  showApp();

  const { name, params } = parseHash();
  const route = ROUTES[name];
  if (!route) return go('home');
  if (!canSee(route)) {
    toast("Your account can't open that page.", 'error');
    return go('home');
  }

  const token = ++renderToken;
  document.title = `${titleOf(route)} | iFind QCU`;
  $('#page-title').textContent = titleOf(route);
  closeMenu();

  $('#app').dataset.route = name; // lets CSS shape the shell per page before content arrives
  const view = $('#view');
  view.innerHTML = loadingSkeleton();
  try {
    const html = await route.render(params);
    if (token !== renderToken) return; // a newer navigation won
    view.innerHTML = html;
    route.mount?.(view, params);
    mounts[name]?.(view, params);
  } catch (err) {
    view.innerHTML = emptyState('This page could not load', err.message, '<a class="btn btn--secondary" href="#/home">Go home</a>');
  }
  renderNav();
}

/** Re-read from the "database" after a commit (Client View Refresh). */
const refresh = () => render();

/** Sign-in cards: numbered and tipped when DEMO_GUIDE exists, else the plain list. */
function demoCards(currentId) {
  const users = typeof DEMO_GUIDE !== 'undefined'
    ? DEMO_GUIDE.map(([email, tip]) => [DB.user.find((u) => u.institutional_email === email), tip])
    : DB.user.slice(0, 6).map((u) => [u, '']);
  return users.map(([u, tip], i) => `
    <button type="button" class="demo-account" data-action="demo-login" data-email="${esc(u.institutional_email)}"${u.user_id === currentId ? ' aria-current="true"' : ''}>
      ${tip ? `<span class="demo-account__step" aria-hidden="true">${i + 1}</span>` : ''}
      <span class="demo-account__text"><b>${esc(u.first_name)} ${esc(u.last_name)}</b>${tip ? `<small>${esc(tip)}</small>` : ''}</span>
      <span class="badge">${esc(find('role', u.role_id).role_name)}</span>
    </button>`).join('');
}

function showLogin() {
  $('#app').hidden = true;
  $('#login-screen').hidden = false;
  document.title = 'Sign in | iFind QCU';
  const demoList = $('#demo-accounts');
  if (!demoList) return; // draft build has no demo accounts
  demoList.innerHTML = demoCards();
}

function showApp() {
  $('#login-screen').hidden = true;
  $('#app').hidden = false;
  const u = Session.user;
  $('#user-chip').innerHTML = `<b>${esc(u.first_name)} ${esc(u.last_name)}</b><span>${esc(Session.role)}</span>`;
  const sw = $('#demo-switch');
  if (sw) sw.innerHTML = typeof DEMO_GUIDE !== 'undefined'
    ? '<button type="button" class="btn btn--ghost-light btn--block" data-action="switch-account">Switch demo account</button>' : '';
  updateConnectionUi();
}

async function signIn(email, btn) {
  const emailField = $('#login-form').email;
  fieldError(emailField, '');
  await withBusy(btn, async () => {
    try {
      Session.user = await api.signIn(email);
    } catch (err) {
      // A refused sign-in belongs on the email field, announced and linked to it
      fieldError(emailField, err.message);
      emailField.focus();
      return;
    }
    Session.save();
    if (location.hash === '' || location.hash === '#/home') render(); else go('home');
    syncBuffer({ quiet: true });
  });
}

function signOut() {
  Session.user = null;
  Session.save();
  location.hash = '';
  showLogin();
}

/** Stop any running drawer animation where it is, so the CSS transition continues from there. */
function freezeDrawer() {
  const sidebar = $('#sidebar');
  if (!sidebar.getAnimations().length) return;
  const current = getComputedStyle(sidebar).transform;
  sidebar.getAnimations().forEach((a) => a.cancel());
  sidebar.style.transform = current;
  sidebar.classList.remove('is-dragging');
  sidebar.getBoundingClientRect(); // commit the presentation value before retargeting
  sidebar.style.transform = '';
}
function openMenu() { freezeDrawer(); $('#app').classList.add('menu-open'); }
function closeMenu() { freezeDrawer(); $('#app').classList.remove('menu-open'); }

/**
 * Swipe the mobile drawer closed. It tracks the finger 1:1, resists past the
 * open edge, and on release uses the projected landing point (not the release
 * point) to decide whether to close, handing the finger's speed to the spring.
 */
function bindDrawerSwipe() {
  const sidebar = $('#sidebar');
  const scrim = $('.scrim');
  let drag = null;

  sidebar.addEventListener('pointerdown', (e) => {
    if (!$('#app').classList.contains('menu-open') || e.pointerType === 'mouse' || prefersReducedMotion()) return;
    drag = { id: e.pointerId, x0: e.clientX, y0: e.clientY, w: sidebar.offsetWidth, vt: velocityTracker(), active: false };
  });
  sidebar.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const dx = e.clientX - drag.x0;
    if (!drag.active) {
      // ~10px of hysteresis before committing to a horizontal drag
      if (Math.abs(dx) < 10 || Math.abs(dx) < Math.abs(e.clientY - drag.y0)) return;
      drag.active = true;
      drag.x0 = e.clientX;
      sidebar.setPointerCapture(e.pointerId);
      sidebar.classList.add('is-dragging');
    }
    const raw = e.clientX - drag.x0;
    const x = raw > 0 ? rubberband(raw, drag.w) : Math.max(raw, -drag.w);
    drag.x = x;
    drag.vt.add(e.clientX);
    sidebar.style.transform = `translateX(${x}px)`;
    scrim.style.opacity = String(1 + Math.min(0, x) / drag.w);
  });
  const end = (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { active, w, x = 0, vt } = drag;
    drag = null;
    if (!active) return;
    const v = vt.get();
    const close = x + project(v) < -w / 2;
    const target = close ? -w : 0;
    // CSS transitions stay off (is-dragging) until the hand-off spring lands,
    // so the class change underneath can't start a second, competing motion.
    const s = spring({ response: 0.35, velocity: relativeVelocity(v, x, target) });
    const anim = sidebar.animate(
      [{ transform: `translateX(${x}px)` }, { transform: `translateX(${target}px)` }],
      { duration: s.duration, easing: s.easing },
    );
    scrim.animate([{ opacity: scrim.style.opacity || 1 }, { opacity: close ? 0 : 1 }], { duration: 250, easing: 'ease-out' });
    sidebar.style.transform = '';
    scrim.style.opacity = '';
    if (close) $('#app').classList.remove('menu-open'); // not closeMenu(): that would freeze this spring
    anim.finished.catch(() => {}).finally(() => sidebar.classList.remove('is-dragging'));
  };
  sidebar.addEventListener('pointerup', end);
  sidebar.addEventListener('pointercancel', () => {
    if (drag?.active) { sidebar.classList.remove('is-dragging'); sidebar.style.transform = ''; scrim.style.opacity = ''; }
    drag = null;
  });
}

/* ---------- 7. Views ---------- */
const mounts = {}; // per-route setup that runs after HTML is in the DOM

const emptyState = (title, text = '', action = '') =>
  `<div class="empty"><b>${esc(title)}</b>${text ? `<span>${esc(text)}</span>` : ''}${action ? `<div>${action}</div>` : ''}</div>`;

/** An escaped CONFIG.office value, or '' when it's empty. Callers leave the sentence out then. */
const officeFact = (key) => esc(CONFIG.office[key] ?? '');

/** The claim → check → pickup path, shown where students wonder what happens next. */
const pickupSteps = () => `
  <section class="pickup" aria-labelledby="pickup-title">
    <h2 id="pickup-title">How pickup works</h2>
    <ol class="pickup__steps">
      <li>
        <b>Claim it</b>
        <span>Find your item and choose “This is mine”. You’ll answer a few questions only the owner would know.</span>
      </li>
      <li>
        <b>The office checks your answers</b>
        <span>${officeFact('reviewTime') ? `Usually within ${officeFact('reviewTime')}. ` : ''}You’ll get a message in your Inbox either way.</span>
      </li>
      <li>
        <b>Pick it up</b>
        <span>Bring your school ID to ${officeFact('pickup')}.${officeFact('hours') ? ` ${officeFact('hours')}.` : ''}</span>
      </li>
    </ol>
  </section>`;

/* ---------- Form validation ----------
   Errors sit next to their field, tied to it with aria-invalid and
   aria-describedby. A field is checked when the person leaves it (once
   they've typed or chosen something), an error clears the moment it's
   fixed, and on submit every problem is listed in a summary at the top
   that takes focus and links to each field. The api.* procedures still
   re-check everything: this layer guides, it doesn't guard. */

const ERROR_ICON = '<svg class="field__error-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>';
let fieldIdSeq = 0;
const ensureId = (el, hint = 'field') => el.id || (el.id = `${hint}-${++fieldIdSeq}`);
const describedBy = (el, id, on) => {
  const ids = new Set((el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
  if (on) ids.add(id); else ids.delete(id);
  if (ids.size) el.setAttribute('aria-describedby', [...ids].join(' ')); else el.removeAttribute('aria-describedby');
};
/** The block a control's label, hint and error belong to. */
const fieldOf = (el) => el.closest('.field, .check') || el.parentElement;

/** Show (or with an empty message, clear) one field's inline error. */
function fieldError(el, message) {
  const field = fieldOf(el);
  const errId = `${ensureId(el, el.name || el.dataset.name)}-error`;
  let err = document.getElementById(errId);
  if (!err && message) {
    err = document.createElement('p');
    err.className = 'field__error';
    err.id = errId;
    err.setAttribute('aria-live', 'polite'); // announced when it appears on leaving a field
    // Right under the control (or its hint), never below unrelated buttons like "Clear".
    // Under a checkbox row it goes after the label, so tapping the error can't toggle the box.
    if (field.matches('.check')) field.after(err);
    else (field.querySelector(':scope > .field__hint') || el).after(err);
  }
  if (message) {
    err.innerHTML = `${ERROR_ICON}<span>${esc(message)}</span>`;
    err.hidden = false;
    el.setAttribute('aria-invalid', 'true');
    describedBy(el, errId, true);
  } else {
    if (err) err.hidden = true;
    el.removeAttribute('aria-invalid');
    describedBy(el, errId, false);
  }
  field.classList.toggle('has-error', Boolean(message));
  return message;
}

/**
 * Wire inline validation onto a form.
 * rules: { fieldName: (value, element, form) => 'message' | '' }. Repeated
 * names (question rows) are checked per element. Non-input targets such as
 * the signature pad opt in with data-name="…" and a tabindex.
 * A one-field form can turn off the summary (focus moves to the field
 * instead) and the required markers.
 */
function wireValidation(form, rules, { summary: useSummary = true, markers = true } = {}) {
  const touched = new WeakSet();
  const formId = ensureId(form, 'form');
  const controls = (name) => $$(`[name="${name}"], [data-name="${name}"]`, form);
  const valueOf = (el) => (el.type === 'checkbox' ? el.checked : el.type === 'file' ? el.files : String(el.value ?? '').trim());
  const nameOf = (el) => el.name || el.dataset.name;

  // Required markers and hint wiring, once. Screen readers get "required"
  // from the attribute; the asterisk is for eyes only.
  let anyRequired = false;
  $$('input, select, textarea, [data-name]', form).forEach((el) => {
    if (el.type === 'hidden') return;
    const field = fieldOf(el);
    const hint = field.querySelector(':scope > .field__hint');
    if (hint) describedBy(el, ensureId(hint, `${ensureId(el, nameOf(el))}-hint`), true);
    if (el.required || el.dataset.required !== undefined) {
      anyRequired = true;
      if (el.required) el.setAttribute('aria-required', 'true');
      if (!markers) return;
      const label = field.querySelector('.field__label') || (field.matches('.check') ? field.querySelector('span') : null);
      if (label && !label.querySelector('.req')) label.insertAdjacentHTML('beforeend', '<span class="req" aria-hidden="true">*</span>');
    }
  });

  // Summary (and the "* means required" note) at the top of the form
  const summary = document.createElement('div');
  summary.className = 'form-errors';
  summary.id = `${formId}-errors`;
  summary.tabIndex = -1;
  summary.hidden = true;
  summary.setAttribute('role', 'alert');
  const head = form.querySelector(':scope > .section-head');
  const anchor = head ? head.nextSibling : form.firstChild;
  if (useSummary) form.insertBefore(summary, anchor);
  if (useSummary && markers && anyRequired) summary.insertAdjacentHTML('afterend', '<p class="form-note small">Fields marked <span class="req" aria-hidden="true">*</span><span class="sr-only">with an asterisk</span> are required.</p>');
  summary.addEventListener('click', (e) => {
    const link = e.target.closest('[data-focus]');
    if (!link) return;
    const el = document.getElementById(link.dataset.focus);
    el?.scrollIntoView({ block: 'center' });
    el?.focus();
  });

  const check = (el) => {
    const rule = rules[nameOf(el)];
    return rule ? fieldError(el, rule(valueOf(el), el, form) || '') : '';
  };

  // Typing marks a field as touched; leaving it checks it. Once a field
  // shows an error it re-checks as you type, so the error clears the
  // moment it's fixed.
  form.addEventListener('input', (e) => {
    const el = e.target;
    if (!rules[nameOf(el)]) return;
    touched.add(el);
    if (el.getAttribute('aria-invalid') === 'true') check(el);
  });
  form.addEventListener('change', (e) => {
    const el = e.target;
    if (!rules[nameOf(el)]) return;
    touched.add(el);
    check(el); // selects, dates, checkboxes and files are "left" the moment they change
  });
  form.addEventListener('focusout', (e) => {
    const el = e.target;
    if (rules[nameOf(el)] && touched.has(el)) check(el);
  });

  /** Check everything; on failure show the summary, focus it, and return false. */
  const validateAll = () => {
    const problems = [];
    for (const name of Object.keys(rules)) {
      for (const el of controls(name)) {
        const message = check(el);
        if (message) problems.push([el, message]);
      }
    }
    if (!problems.length) { summary.hidden = true; return true; }
    if (!useSummary) { problems[0][0].focus(); return false; }
    const count = problems.length === 1 ? 'There is 1 problem' : `There are ${problems.length} problems`;
    summary.innerHTML = `
      <p class="form-errors__title">${ERROR_ICON}<span>${count} to fix before sending:</span></p>
      <ul>${problems.map(([el, message]) => `<li><button type="button" class="form-errors__link" data-focus="${ensureId(el, nameOf(el))}">${esc(message)}</button></li>`).join('')}</ul>`;
    summary.hidden = false;
    summary.focus();
    return false;
  };

  return {
    validateAll,
    check,
    /** For errors found later (a file that won't read, a value the server rejects). */
    setError: (name, message) => { const el = controls(name)[0]; if (el) fieldError(el, message); },
  };
}

/** Placeholder shapes while a page loads; it only fades in if loading takes a moment. */
const loadingSkeleton = () => `
  <div class="skeleton" aria-hidden="true">
    <div class="skeleton__block skeleton__block--panel"></div>
    <div class="skeleton__row">${'<div class="skeleton__block skeleton__block--tag"></div>'.repeat(4)}</div>
  </div>
  <p class="sr-only" role="status">Loading…</p>`;

const statusStamp = (status, labels = ITEM_STATUS) => `<span class="stamp stamp--${esc(status)}">${esc(labels[status] ?? status)}</span>`;

const statusBadge = (status, labels = ITEM_STATUS) => {
  // One meaning per colour: green = good news, amber = waiting on someone,
  // red = a final no. Normal states (still looking, in custody, retained) stay neutral.
  const tone = {
    returned: 'green', resolved: 'green', approved: 'green', awaiting_release: 'green', released: 'green', synced: 'green', confirmed: 'green',
    rejected: 'red', disposed: 'red', failed: 'red',
    pending_surrender: 'amber', claim_pending: 'amber', pending: 'amber', pending_disposal: 'amber', suggested: 'amber',
  }[status] || '';
  return `<span class="badge ${tone ? `badge--${tone}` : ''}">${esc(labels[status] ?? status)}</span>`;
};

const tabsBar = (items, active) => `
  <div class="tabs" role="tablist">
    ${items.map(([key, label, to]) => `<button role="tab" aria-selected="${key === active}" data-action="nav" data-to="${esc(to)}">${esc(label)}</button>`).join('')}
  </div>`;

/** Where an item physically is, in plain words, for statuses that need it. */
const STATUS_WHERE = {
  pending_surrender: 'Not in storage yet',
  in_custody: 'In the storage locker, New Academic Building',
  claim_pending: 'In the storage locker, New Academic Building',
  awaiting_release: 'In the storage locker, New Academic Building, ready to pick up',
};

/** "Your claim: Being checked" (one wording for the viewer's own claim, everywhere). */
const claimBadge = (claimStatus) =>
  `<span class="badge badge--${claimStatus === 'approved' ? 'green' : 'amber'}">Your claim: ${esc(CLAIM_STATUS[claimStatus])}</span>`;

/** What the viewer has to do with each item: their live claims and their possible matches. */
const personalFrom = (mine) => ({
  claims: Object.fromEntries(mine.claims.filter((c) => ['pending', 'approved'].includes(c.claim_status)).map((c) => [c.report_id, c.claim_status])),
  matches: Object.fromEntries(mine.matches.map((x) => [x.found.report_id, x.lost.item_name])),
});
const NO_PERSONAL = { claims: {}, matches: {} };

/** A small luggage tag that links a lost report to the found item that may match it. */
const miniTag = (found) => `
  <button type="button" class="mini-tag" data-action="open-item" data-id="${found.report_id}">
    <span class="mini-tag__name"><span class="sr-only">See the found item: </span>${esc(found.item_name)}</span>
    <span class="mini-tag__where">Found in ${esc(shortBuilding(found.building))} · ${relDate(found.date_occurred)}</span>
    <svg class="mini-tag__go" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
  </button>`;

function tagCard(item, personal = NO_PERSONAL) {
  const photo = safeImg(item.photos?.[0]?.file_path);
  const verb = item.report_type === 'lost' ? 'Lost in' : 'Found in';
  const myClaim = personal.claims[item.report_id];
  const myLostName = personal.matches[item.report_id];
  const where = STATUS_WHERE[item.item_status];
  // The chip says what the item means to *this* viewer before its general status
  const chip = myClaim
    ? `<span class="stamp stamp--${myClaim}">Your claim: ${esc(CLAIM_STATUS[myClaim])}</span>`
    : myLostName
      ? `<span class="stamp stamp--match">May be your ${esc(myLostName)}</span>`
      : `<span class="stamp stamp--${esc(item.item_status)}">${esc(ITEM_STATUS[item.item_status] ?? item.item_status)}${where ? `<span class="sr-only">, ${esc(where[0].toLowerCase() + where.slice(1))}</span>` : ''}</span>`;
  return `
    <button type="button" class="tag ${item.report_type === 'lost' ? 'tag--lost' : ''} ${myLostName && !myClaim ? 'tag--match' : ''}" data-action="open-item" data-id="${item.report_id}">
      ${photo ? `<img class="tag__thumb" src="${photo}" alt="">` : `<span class="tag__thumb">${icon(CATEGORY_ICON[item.category] ?? 'tag')}</span>`}
      <span class="tag__name">${esc(item.item_name)}</span>
      <span class="tag__ref"><span class="tag__code">${esc(item.ref)}</span> · ${esc(item.category)}</span>
      <span class="tag__where" title="${verb} ${esc(item.building)}, ${fmtDate(item.date_occurred)}">${verb} ${esc(shortBuilding(item.building))} · ${relDate(item.date_occurred)}</span>
      ${chip}
    </button>`;
}

const optionList = (rows, idKey, labelFn, selected, placeholder) =>
  `<option value="">${esc(placeholder)}</option>` +
  rows.map((r) => `<option value="${r[idKey]}" ${String(selected) === String(r[idKey]) ? 'selected' : ''}>${esc(labelFn(r))}</option>`).join('');

/* Home */
function officeTiles(counts) {
  const tasks = [
    ['registry', counts.turnovers, 'To receive', 'officeWork'],
    ['claims', counts.claims, 'Claims to review', 'reviewClaims'],
    ['release', counts.releases, 'Waiting for pickup', 'officeWork'],
    ['matches', counts.matches, 'Possible matches', 'reviewMatches'],
    ['disposal', counts.disposals, 'Ready to dispose', 'viewDisposal'],
  ].filter(([, , , action]) => can(action));
  return `<div class="tiles">${tasks.map(([route, n, label]) => `
    <a class="tile ${n ? 'tile--due' : ''}" href="#/${route}">
      <span class="tile__num">${n}</span><span class="tile__label">${label}</span>
    </a>`).join('')}</div>`;
}

async function viewHome() {
  const user = Session.user;
  const [recent, mine, counts, queued] = await Promise.all([
    api.catalog(),
    api.myActivity(user.user_id),
    Session.isConsole ? api.consoleCounts() : Promise.resolve(null),
    IntakeBuffer.all(),
  ]);
  const inStorage = recent.filter((r) => ['in_custody', 'claim_pending'].includes(r.item_status));
  const openLost = mine.reports.filter((r) => r.report_type === 'lost' && r.item_status === 'open');
  const activeClaims = mine.claims.filter((c) => ['pending', 'approved'].includes(c.claim_status));
  const personal = personalFrom(mine);

  // Found items that may be the viewer's go first, so they never fall below the fold
  const pinned = inStorage.filter((r) => personal.matches[r.report_id]);
  const shown = [...pinned, ...inStorage.filter((r) => !personal.matches[r.report_id])].slice(0, Math.max(4, pinned.length));

  const recentBlock = `
    <section>
      <div class="section-head">
        <div><h2>Recently found</h2><p class="small">Kept in the storage locker at the New Academic Building.</p></div>
        <a href="#/catalog">Browse all found items</a>
      </div>
      ${inStorage.length
        ? `<div class="tag-grid">${shown.map((r) => tagCard(r, personal)).join('')}</div>`
        : emptyState(
          'Nothing in storage right now',
          'Items show up here as soon as someone turns them in. If you lost something, report it and we’ll tell you when a match comes in.',
          can('reportLost') ? '<a class="btn" href="#/report?type=lost">Report a lost item</a>' : '',
        )}
    </section>`;

  if (counts) {
    return `
      ${pendingPanel(queued.filter((q) => q.user_id === user.user_id))}
      <section>
        <div class="section-head">
          <h2 class="greeting">Hi, ${esc(user.first_name)}</h2>
          <a class="btn btn--secondary btn--small" href="#/report?type=found">Log a found item</a>
        </div>
        ${officeTiles(counts)}
      </section>
      ${recentBlock}`;
  }

  // Each row reads top to bottom: the item, then its status and what that means.
  // The status sits inside the link so it's announced with the name.
  const statusLine = (badge, note, strong = false) =>
    `<span class="list__status">${badge}<span class="small ${strong ? 'list__note--strong' : 'muted'}">${esc(note)}</span></span>`;

  const lostRow = (r) => {
    const matches = mine.matches.filter((x) => x.lost.report_id === r.report_id);
    if (!matches.length) {
      return `<li><button type="button" class="list__main list__link" data-action="open-item" data-id="${r.report_id}"><b>${esc(r.item_name)}</b>${statusLine(statusBadge(r.item_status), 'You reported this lost')}</button></li>`;
    }
    const confirmed = matches.some((x) => x.confirmed);
    const note = confirmed ? 'The office thinks a found item is yours' : `A found item may match${matches.length > 1 ? ` (${matches.length})` : ''}`;
    return `
      <li class="match-row">
        <button type="button" class="list__main list__link" data-action="open-item" data-id="${r.report_id}">
          <b>${esc(r.item_name)}</b>${statusLine('<span class="badge badge--amber">Possible match</span>', note, true)}
        </button>
        ${matches.map((x) => miniTag(x.found)).join('')}
      </li>`;
  };

  // Returning students came back to check on something, so their items lead the page
  const returning = openLost.length > 0 || activeClaims.length > 0;
  const myItems = returning ? `
    <section class="panel your-items">
      <div class="section-head"><h2>Your items</h2><a href="#/mine">See all your items</a></div>
      <ul class="list">
        ${activeClaims.map((c) => `<li><a class="list__main list__link" href="#/mine?tab=claims"><b>${esc(c.item.item_name)}</b>${statusLine(claimBadge(c.claim_status), STATUS_WHERE[c.item.item_status] ?? 'Your claim')}</a></li>`).join('')}
        ${openLost.map(lostRow).join('')}
      </ul>
    </section>` : `
    <section class="panel your-items your-items--empty">
      <div class="section-head"><h2>Your items</h2><a href="#/mine">See all your items</a></div>
      <p class="muted">Nothing open right now. Items you report or claim will show up here.</p>
    </section>`;

  // The search band: the opening statement for a first visit, a compact utility for a return visit
  const searchBand = `
    <section class="hero ${returning ? 'hero--compact' : ''}">
      <div>
        <h2 class="${returning ? 'sr-only' : ''}">${returning ? 'Search or report' : 'Lost something?'}</h2>
        <form class="hero-search" id="hero-search" role="search">
          <label class="sr-only" for="hero-q">Search found items</label>
          <input id="hero-q" type="search" name="q" placeholder="Try “umbrella” or “ID”">
          <button class="btn" type="submit">Search</button>
        </form>
      </div>
      <div class="hero__side">
        <a class="hero__choice" href="#/report?type=lost"><b>I lost something</b></a>
        <a class="hero__choice" href="#/report?type=found"><b>I found something</b></a>
      </div>
    </section>`;

  // The page ends on what happens next, so the visit closes with an answer, not a question
  return returning
    ? `${myItems}${searchBand}${recentBlock}${pickupSteps()}`
    : `${searchBand}${myItems}${recentBlock}${pickupSteps()}`;
}
mounts.home = (root) => {
  $('#hero-search', root)?.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = new FormData(e.target).get('q').trim();
    go(`catalog${q ? `?q=${encodeURIComponent(q)}` : ''}`);
  });
};

/* Catalog */
async function viewCatalog(params) {
  const [{ categories, locations }, items, mine] = await Promise.all([api.lookups(), api.catalog(params), api.myActivity(Session.user.user_id)]);
  const personal = personalFrom(mine);
  const filtered = params.q || params.category || params.location;
  return `
    <form class="searchbar" id="catalog-filters" role="search">
      <input type="search" name="q" value="${esc(params.q || '')}" placeholder="Search found items" aria-label="Search found items">
      <select name="category" aria-label="Category">${optionList(categories, 'category_id', (c) => c.category_name, params.category, 'All categories')}</select>
      <select name="location" aria-label="Building">${optionList(locations, 'location_id', (l) => l.building_name, params.location, 'All buildings')}</select>
      <button class="btn" type="submit">Search</button>
    </form>
    ${filtered ? `<p class="result-line">${items.length} result${items.length === 1 ? '' : 's'} <a href="#/catalog">Clear</a></p>` : ''}
    <section>
      ${items.length
        ? `<div class="tag-grid">${items.map((r) => tagCard(r, personal)).join('')}</div>`
        : emptyState('Nothing found', 'Try another word or category.', can('reportLost') ? '<a class="btn" href="#/report?type=lost">Report it as lost</a>' : '')}
    </section>`;
}
mounts.catalog = (root) => {
  const form = $('#catalog-filters', root);
  const apply = () => {
    const data = new URLSearchParams([...new FormData(form)].filter(([, v]) => String(v).trim()));
    go(`catalog${data.toString() ? `?${data}` : ''}`);
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); apply(); });
  form.addEventListener('change', (e) => { if (e.target.tagName === 'SELECT') apply(); });
};

/* Report */
function reportChooser() {
  return `
    <div class="chooser">
      <a class="choice" href="#/report?type=lost">
        <span class="choice__icon">${icon('search')}</span>
        <b>I lost something</b>
        <span>We'll let you know if it turns up.</span>
      </a>
      <a class="choice choice--found" href="#/report?type=found">
        <span class="choice__icon">${icon('tag')}</span>
        <b>I found something</b>
        <span>Help it get back to its owner.</span>
      </a>
    </div>`;
}

async function viewReport(params) {
  const canLost = can('reportLost');
  if (canLost && !['lost', 'found'].includes(params.type)) return reportChooser();
  const { categories, locations } = await api.lookups();
  const lost = canLost && params.type === 'lost';
  return `
    <form class="panel panel--narrow stack" id="report-form" novalidate>
      <input type="hidden" name="report_type" value="${lost ? 'lost' : 'found'}">
      <div class="section-head">
        <h2>${lost ? 'What did you lose?' : 'What did you find?'}</h2>
        ${canLost ? '<a href="#/report" class="small">Change</a>' : ''}
      </div>

      <fieldset class="stack fieldset">
        <legend>The item</legend>
        <label class="field"><span class="field__label">Item</span>
          <input type="text" name="item_name" maxlength="120" required autocomplete="off" placeholder="e.g. Black umbrella"></label>

        <label class="field"><span class="field__label">Category</span>
          <select name="category_id" required>${optionList(categories, 'category_id', (c) => c.category_name, '', 'Choose one')}</select></label>

        <label class="field"><span class="field__label">Description <span class="optional">optional</span></span>
          <textarea name="item_description" maxlength="1000" placeholder="Colour, brand, size"></textarea></label>

        <label class="field"><span class="field__label">Hidden details <span class="optional">optional</span></span>
          <textarea name="distinguishing_marks" maxlength="500" placeholder="Stickers, scratches, names written on it"></textarea>
          <span class="field__hint">${can('myItems') ? 'Only you and the custodians' : 'Only custodians'} can see this.${lost ? '' : ' It helps them check claims.'}</span></label>

        <label class="field"><span class="field__label">Photos <span class="optional">optional, up to 3</span></span>
          <input type="file" name="photos" accept="image/png,image/jpeg,image/webp" multiple>
          <span class="field__hint">PNG, JPG or WebP, up to 2 MB each.</span>
          <span class="photo-previews" id="photo-previews"></span></label>
      </fieldset>

      <fieldset class="stack fieldset">
        <legend>Where and when</legend>
        <div class="grid-2">
          <label class="field"><span class="field__label">${lost ? 'Date lost' : 'Date found'}</span>
            <input type="date" name="date_occurred" max="${todayStr()}" value="${todayStr()}" required></label>
          <label class="field"><span class="field__label">Building</span>
            <select name="location_id" required>${optionList(locations, 'location_id', (l) => l.building_name, '', 'Choose a building')}</select></label>
        </div>

        <label class="field"><span class="field__label">Where exactly?${lost ? ' <span class="optional">if you remember</span>' : ''}</span>
          <input type="text" name="location_details" maxlength="200" ${lost ? '' : 'required'} placeholder="e.g. 3rd floor, Room 305, near the window"></label>
      </fieldset>

      ${lost ? '' : `
      <fieldset class="stack fieldset">
        <legend>Security question</legend>
        <p class="field__hint">Something only the owner would know. They'll need to answer it to claim the item.</p>
        <div id="question-list" class="stack"></div>
        <button type="button" class="btn btn--secondary btn--small" data-action="add-question">Add another question</button>
      </fieldset>`}

      <div class="form-actions">
        <button type="submit" class="btn" id="report-submit">Submit</button>
        <a href="#/home" class="btn btn--secondary">Cancel</a>
      </div>
    </form>`;
}

/** One question-and-answer row. The first row of a found report is required. */
const questionRow = (first = false) => `
  <div class="question-row">
    <label class="field"><span class="field__label">Question</span><input type="text" name="q_text" maxlength="200" ${first ? 'required' : ''} autocomplete="off" placeholder="What sticker is on it?"></label>
    <label class="field"><span class="field__label">Answer</span><input type="text" name="q_answer" maxlength="120" ${first ? 'required' : ''} autocomplete="off" placeholder="A cat"></label>
    <button type="button" class="btn btn--secondary btn--small" data-action="remove-question" aria-label="Remove question">Remove</button>
  </div>`;

async function readImages(fileList, max = 3) {
  const files = [...fileList];
  if (files.length > max) throw new Error(`Choose up to ${max} photos.`);
  for (const f of files) {
    if (!/^image\/(png|jpeg|webp)$/.test(f.type)) throw new Error(`${f.name} isn't a PNG, JPG, or WebP image.`);
    if (f.size > 2 * 1024 * 1024) throw new Error(`${f.name} is larger than 2 MB.`);
  }
  return Promise.all(files.map((f) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve({ name: f.name, dataUrl: reader.result });
    reader.onerror = () => reject(new Error(`Couldn't read ${f.name}.`));
    reader.readAsDataURL(f);
  })));
}

/** Reads chosen photos for preview; a bad file is reported on the field itself (onError). */
function wirePhotoInput(input, previewEl, onError = (message) => message && toast(message, 'error')) {
  let photos = [];
  input.addEventListener('change', async () => {
    try {
      photos = await readImages(input.files);
      previewEl.innerHTML = photos.map((p) => `<img src="${safeImg(p.dataUrl)}" alt="${esc(p.name)}">`).join('');
      onError('');
    } catch (err) {
      photos = [];
      input.value = '';
      previewEl.innerHTML = '';
      onError(err.message);
    }
  });
  return () => photos;
}

mounts.report = (root) => {
  const form = $('#report-form', root);
  if (!form) return; // chooser screen
  const list = $('#question-list', root);
  if (list) list.innerHTML = questionRow(true);
  const found = form.report_type.value === 'found';

  // Same rules as validateReport(), but per field and in plain words
  const rowOf = (el) => el.closest('.question-row');
  const pairs = () => $$('.question-row', form).map((row) => [$('[name=q_text]', row).value.trim(), $('[name=q_answer]', row).value.trim()]);
  const v = wireValidation(form, {
    item_name: (val) => (!val ? 'Enter the item name.' : val.length < 3 ? 'Use at least 3 characters, for example "Umbrella".' : ''),
    category_id: (val) => (val ? '' : 'Choose a category.'),
    date_occurred: (val) => (!val ? 'Enter the date.' : val > todayStr() ? "The date can't be in the future." : ''),
    location_id: (val) => (val ? '' : 'Choose a building.'),
    location_details: (val) => (found && val.length < 3 ? 'Say where exactly you found it, for example "Room 305, near the window".' : ''),
    q_text: (val, el) => {
      const answer = $('[name=q_answer]', rowOf(el)).value.trim();
      if (!val && answer) return 'Add the question this answer goes with.';
      const isFirst = rowOf(el) === $('.question-row', form);
      if (found && isFirst && !val && !pairs().some(([q, a]) => q && a)) return 'Add a question only the owner could answer.';
      return '';
    },
    q_answer: (val, el) => {
      const question = $('[name=q_text]', rowOf(el)).value.trim();
      return question && !val ? 'Add the answer to this question.' : '';
    },
  });
  const getPhotos = wirePhotoInput(form.photos, $('#photo-previews', root), (message) => v.setError('photos', message));
  form.item_name.focus();

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!v.validateAll()) return;
    const fd = new FormData(form);
    const type = fd.get('report_type');
    const payload = {
      report_type: type,
      item_name: fd.get('item_name'),
      category_id: fd.get('category_id'),
      location_id: fd.get('location_id'),
      location_details: fd.get('location_details'),
      date_occurred: fd.get('date_occurred'),
      item_description: fd.get('item_description'),
      distinguishing_marks: fd.get('distinguishing_marks'),
      photos: getPhotos(),
      questions: list
        ? $$('.question-row', list).map((row) => ({ question_text: $('[name=q_text]', row).value, expected_answer: $('[name=q_answer]', row).value }))
        : [],
    };

    try {
      validateReport(payload); // local form validation
    } catch (err) {
      toast(err.message, 'error');
      return;
    }

    const btn = $('#report-submit', form);
    if (isOffline()) {
      await withBusy(btn, async () => {
        await IntakeBuffer.put({ uuid: uuid(), user_id: Session.user.user_id, device_id: deviceId(), queued_at: nowIso(), payload });
        toast("Saved. It'll send when you're back online.", 'warn');
        go(can('myItems') ? 'mine' : 'home');
      });
      return;
    }

    await withBusy(btn, async () => {
      await api.fileReport(payload);
      const foundToast = can('reportLost') ? 'Thanks! Please hand the item to the guard on duty at the New Academic Building.' : "Logged. It's waiting under Storage → To receive.";
      toast(type === 'found' ? foundToast : "Report sent. We'll notify you if it turns up.", 'success');
      go(can('myItems') ? 'mine' : 'home');
    });
  });
};

/* My items */
function pendingPanel(queued) {
  return queued.length ? `
    <section class="panel panel--warn">
      <div class="section-head">
        <h2>Not sent yet</h2>
        <button class="btn btn--small" data-action="sync-now" ${isOffline() ? 'disabled' : ''}>Send now</button>
      </div>
      <ul class="list">${queued.map((q) => `
        <li><span class="list__main"><b>${esc(q.payload.item_name)}</b><span class="muted small">Saved ${fmtDateTime(q.queued_at)}</span></span>
        <span class="badge badge--amber">Waiting for internet</span></li>`).join('')}
      </ul>
    </section>` : '';
}

function claimTimeline(c) {
  const steps = ['Sent', 'Checked', 'Approved', 'Picked up'];
  const reached = { pending: 1, rejected: 2, approved: 3, released: 4 }[c.claim_status];
  return `<ol class="timeline">${steps.map((s, i) => {
    let cls = i < reached ? 'is-done' : '';
    let label = s;
    if (c.claim_status === 'rejected' && i === 2) { cls = 'is-failed'; label = 'Not approved'; }
    return `<li class="${cls}">${label}</li>`;
  }).join('')}</ol>`;
}

async function viewMine(params) {
  const [data, queued] = await Promise.all([api.myActivity(Session.user.user_id), IntakeBuffer.all()]);
  const mineQueued = queued.filter((q) => q.user_id === Session.user.user_id);
  const tab = params.tab === 'claims' ? 'claims' : 'reports';

  const reports = data.reports.length
    ? `<div class="tag-grid">${data.reports.map((r) => tagCard(r)).join('')}</div>`
    : emptyState('No reports yet', '', '<a class="btn" href="#/report">Report an item</a>');

  const claims = data.claims.length ? data.claims.map((c) => `
    <article class="claim-card">
      <div class="row row--between">
        <b>${esc(c.item.item_name)}</b>
        ${statusBadge(c.claim_status, CLAIM_STATUS)}
      </div>
      ${claimTimeline(c)}
      ${c.claim_status === 'approved' ? `<p class="note" style="margin-top:12px">Ready! Bring your school ID to ${esc(CONFIG.office.pickup)}.</p>` : ''}
      ${c.admin_remarks && c.claim_status !== 'approved' ? `<p class="small" style="margin-top:12px"><b>Note from the office:</b> ${esc(c.admin_remarks)}</p>` : ''}
    </article>`).join('')
    : emptyState('No claims yet', 'Found your item? Open it and tap "This is mine".', '<a class="btn btn--secondary" href="#/catalog">Browse found items</a>');

  return `
    ${pendingPanel(mineQueued)}
    <section>
      ${tabsBar([
        ['reports', `My reports (${data.reports.length})`, 'mine'],
        ['claims', `My claims (${data.claims.length})`, 'mine?tab=claims'],
      ], tab)}
      ${tab === 'claims' ? claims : reports}
    </section>`;
}

/* Inbox */
async function viewInbox() {
  const items = await api.notifications(Session.user.user_id);
  const unread = items.some((n) => !n.is_read);
  const target = (n) => (n.report_id ? `data-report="${n.report_id}"` : '') + (n.claim_id ? ` data-claim="${n.claim_id}"` : '');
  if (!items.length) return emptyState('No messages yet');
  return `
    <section class="panel panel--narrow">
      ${unread ? '<div class="section-head section-head--end"><button class="btn btn--secondary btn--small" data-action="read-all">Mark all as read</button></div>' : ''}
      <ul class="list">${items.map((n) => `
        <li class="notif ${n.is_read ? '' : 'is-unread'}" data-action="open-notif" data-id="${n.notification_id}" ${target(n)} tabindex="0" role="button">
          <span class="list__main"><b>${esc(n.message)}</b>
          <span class="muted small">${fmtDateTime(n.date_sent)}</span></span>
          ${n.report_id || n.claim_id ? '<svg class="notif__go" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>' : ''}
        </li>`).join('')}</ul>
    </section>`;
}

/* Office: storage */
async function viewRegistry(params) {
  const tab = params.tab === 'storage' ? 'storage' : 'turnover';
  const [queue, registry] = await Promise.all([api.turnoverQueue(), api.registry()]);
  const stored = registry.filter((r) => ['retained', 'pending_disposal'].includes(r.disposal_status));
  const tabs = tabsBar([
    ['turnover', `To receive (${queue.length})`, 'registry'],
    ['storage', `In storage (${stored.length})`, 'registry?tab=storage'],
    ['all', 'All records', 'registry?tab=all'],
  ], params.tab === 'all' ? 'all' : tab);

  if (tab === 'turnover' && params.tab !== 'all') {
    return `<section>${tabs}
      ${queue.length ? `<ul class="list panel">${queue.map((r) => `
        <li><button type="button" class="list__main list__link" data-action="open-item" data-id="${r.report_id}">
            <b>${esc(r.item_name)}</b>
            <span class="muted small">From ${esc(r.reporter)}, found at ${esc(r.location)}</span></button>
          <button class="btn btn--small" data-action="receive" data-id="${r.report_id}">Receive</button></li>`).join('')}</ul>`
        : emptyState('Nothing to receive')}
    </section>`;
  }

  const rows = params.tab === 'all' ? registry : stored;
  return `<section>${tabs}
    ${rows.length ? `<div class="table-wrap"><table>
      <thead><tr><th>Item</th><th>Received</th><th>Keep until</th><th>Status</th></tr></thead>
      <tbody>${rows.map((c) => `<tr>
        <td><a href="#" data-action="open-item" data-id="${c.report_id}">${esc(c.item.item_name)}</a></td>
        <td>${fmtDate(c.date_deposited)}<br><span class="muted">by ${esc(c.receiver)}</span></td>
        <td>${fmtDate(c.retention_deadline)}${params.tab !== 'all' && daysUntil(c.retention_deadline) < 0 ? ' <span class="badge badge--amber">Overdue</span>' : ''}</td>
        <td>${statusBadge(c.disposal_status, DISPOSAL_STATUS)}</td>
      </tr>`).join('')}</tbody></table></div>`
      : emptyState('Storage is empty')}
  </section>`;
}

/* Office: claims */
async function viewClaims() {
  const claims = await api.pendingClaims();
  if (!claims.length) return emptyState('All caught up', 'No claims to review.');
  return `<section>
    ${claims.map((c) => {
      const correct = c.answers.filter((a) => a.is_correct).length;
      return `
      <article class="claim-card">
        <div class="row row--between">
          <div class="list__main">
            <b>${esc(c.item.item_name)}</b>
            <span class="muted small">${esc(c.claimant.first_name)} ${esc(c.claimant.last_name)} (${esc(c.claimant.school_id_no || 'no ID')}), ${fmtDate(c.date_filed)}</span>
          </div>
          <span class="row">
            ${c.competing ? `<span class="badge badge--red">+${c.competing} other claim${c.competing > 1 ? 's' : ''}</span>` : ''}
            <span class="badge ${correct === c.answers.length ? 'badge--green' : 'badge--amber'}">${correct}/${c.answers.length} correct</span>
          </span>
        </div>
        <div class="review">
          <div class="stack">
            <div class="answers">${c.answers.map((a) => `
              <div class="answer ${a.is_correct ? 'answer--ok' : 'answer--bad'}">
                <span class="answer__mark" aria-label="${a.is_correct ? 'Correct' : 'Wrong'}">${a.is_correct ? '&#10003;' : '&#10005;'}</span>
                <span class="small muted">${esc(a.question?.question_text)}</span>
                <span><q>${esc(a.submitted_answer)}</q></span>
                <span class="small muted">Correct answer: ${esc(a.question?.expected_answer)}</span>
              </div>`).join('')}</div>
            <div class="private"><b>Hidden details</b><br>${esc(c.item.distinguishing_marks || 'None')}</div>
          </div>
          <div class="stack">
            <div><b class="small">Their explanation</b><p class="statement small">${esc(c.ownership_statement)}</p></div>
            ${c.proofs.length ? `<div class="photo-previews">${c.proofs.map((p) => `<img src="${safeImg(p.file_path)}" alt="Proof from claimant">`).join('')}</div>` : ''}
            <label class="field"><span class="field__label">Note to claimant <span class="optional">required if rejecting</span></span>
              <textarea id="remarks-${c.claim_id}" maxlength="500" rows="2"></textarea></label>
            <div class="row">
              <button class="btn btn--success" data-action="review" data-id="${c.claim_id}" data-decision="approved">Approve</button>
              <button class="btn btn--danger" data-action="review" data-id="${c.claim_id}" data-decision="rejected">Reject</button>
            </div>
          </div>
        </div>
      </article>`;
    }).join('')}
  </section>`;
}

/* Office: pickups */
async function viewRelease(params) {
  const { ready, history } = await api.releaseQueue();
  const tab = params.tab === 'history' ? 'history' : 'ready';
  const tabs = tabsBar([
    ['ready', `Waiting (${ready.length})`, 'release'],
    ['history', 'Released', 'release?tab=history'],
  ], tab);

  if (tab === 'ready') {
    return `<section>${tabs}
      ${ready.length ? `<ul class="list panel">${ready.map((c) => `
        <li><span class="list__main"><b>${esc(c.item.item_name)}</b>
          <span class="muted small">For ${esc(c.claimant.first_name)} ${esc(c.claimant.last_name)}</span></span>
          <button class="btn btn--small" data-action="release" data-id="${c.claim_id}">Release</button></li>`).join('')}</ul>`
        : emptyState('No one is waiting')}
    </section>`;
  }

  return `<section>${tabs}
    ${history.length ? `<div class="table-wrap"><table>
      <thead><tr><th>Date</th><th>Item</th><th>Given to</th><th>School ID</th><th>By</th><th>Signature</th></tr></thead>
      <tbody>${history.map((h) => `<tr>
        <td>${fmtDateTime(h.date_released)}</td>
        <td>${esc(h.item?.item_name)}</td>
        <td>${esc(h.claimant_full_name)}, ${esc(h.claimant_age)}</td>
        <td>${esc(h.claimant_school_id)}</td>
        <td>${esc(h.releaser)}</td>
        <td>${safeImg(h.digital_signature) ? `<img class="signature-img" src="${safeImg(h.digital_signature)}" alt="Signature of ${esc(h.claimant_full_name)}">` : '<span class="muted">On paper</span>'}</td>
      </tr>`).join('')}</tbody></table></div>`
      : emptyState('Nothing released yet')}
  </section>`;
}

/* Office: matches */
async function viewMatches() {
  const matches = await api.matches();
  const open = matches.filter((m) => m.match_status === 'suggested');
  const done = matches.filter((m) => m.match_status !== 'suggested');
  const pair = (m) => `
    <span class="pair">
      <a href="#" data-action="open-item" data-id="${m.lost.report_id}"><span class="muted small">Lost</span><b>${esc(m.lost.item_name)}</b></a>
      <a href="#" data-action="open-item" data-id="${m.found.report_id}"><span class="muted small">Found</span><b>${esc(m.found.item_name)}</b></a>
    </span>`;

  return `
    <section>
      ${open.length ? `<ul class="list panel">${open.map((m) => `
        <li>${pair(m)}
          <span class="score"><span class="score__track"><span class="score__fill" style="width:${Math.round(m.match_score * 100)}%"></span></span>${Math.round(m.match_score * 100)}%</span>
          <span class="row">
            <button class="btn btn--small" data-action="match" data-id="${m.match_id}" data-status="confirmed">Same item</button>
            <button class="btn btn--secondary btn--small" data-action="match" data-id="${m.match_id}" data-status="dismissed">Not a match</button>
          </span></li>`).join('')}</ul>`
        : emptyState('No new matches')}
    </section>
    ${done.length ? `
    <details class="panel">
      <summary>Already checked (${done.length})</summary>
      <ul class="list">${done.map((m) => `<li>${pair(m)}${statusBadge(m.match_status, { confirmed: 'Same item', dismissed: 'Not a match' })}</li>`).join('')}</ul>
    </details>` : ''}`;
}

/* Office: disposal */
async function viewDisposal() {
  const rows = await api.disposalQueue();
  const due = rows.filter((r) => r.daysLeft < 0);
  const soon = rows.filter((r) => r.daysLeft >= 0 && r.daysLeft <= 30);
  const approver = can('approveDisposal');
  // The approve action sits under the count, so the table fits a phone
  const table = (list, isDue) => `<div class="table-wrap"><table>
    <thead><tr><th>Item</th><th>Keep until</th>${isDue ? '<th>Approvals</th>' : ''}</tr></thead>
    <tbody>${list.map((r) => `<tr>
      <td>${esc(r.item.item_name)}</td>
      <td>${fmtDate(r.retention_deadline)}<br><span class="muted">${r.daysLeft < 0 ? `${Math.abs(r.daysLeft)} days ago` : `in ${r.daysLeft} days`}</span></td>
      ${isDue ? `<td>${r.approverOne ? `1 of 2 <span class="muted">(${esc(r.approverOne)})</span>` : '0 of 2'}
        ${approver ? `<div class="disposal-action">${r.approvedByMe
          ? '<span class="muted">Waiting for another custodian</span>'
          : `<button class="btn btn--danger btn--small" data-action="dispose" data-id="${r.custody_id}">Approve</button>`}</div>` : ''}</td>` : ''}
    </tr>`).join('')}</tbody></table></div>`;

  return `
    <section>
      <div class="section-head"><h2>Ready to dispose</h2><span class="muted small">${approver ? 'Needs 2 different approvers' : 'Two different custodians must approve.'}</span></div>
      ${due.length ? table(due, true) : emptyState('Nothing to dispose')}
    </section>
    ${soon.length ? `<section><div class="section-head"><h2>Coming up</h2></div>${table(soon, false)}</section>` : ''}`;
}

/* Office: stats */
async function viewHotspots() {
  const { byLocation, byCategory, closed, totalFound } = await api.hotspots();
  const maxLoc = Math.max(1, ...byLocation.map((l) => l.lost + l.found));
  const maxCat = Math.max(1, ...byCategory.map((c) => c.count));
  return `
    <div class="tiles">
      <div class="tile"><span class="tile__num">${totalFound}</span><span class="tile__label">Items found</span></div>
      <div class="tile"><span class="tile__num">${closed}</span><span class="tile__label">Returned to owners</span></div>
    </div>
    <section class="panel">
      <h2 class="panel__title">By building</h2>
      <div class="legend"><span><i class="legend__lost"></i>Lost</span><span><i class="legend__found"></i>Found</span></div>
      <div class="bars">${byLocation.map((l) => `
        <div class="bar"><span>${esc(l.label)}</span>
          <span class="bar__track" role="img" aria-label="${l.lost} lost, ${l.found} found">
            <span class="bar__lost" style="width:${(l.lost / maxLoc) * 100}%"></span>
            <span class="bar__found" style="width:${(l.found / maxLoc) * 100}%"></span>
          </span><span class="num">${l.lost + l.found}</span></div>`).join('')}
      </div>
    </section>
    <section class="panel">
      <h2 class="panel__title">By item type</h2>
      <div class="bars">${byCategory.map((c) => `
        <div class="bar"><span>${esc(c.label)}</span>
          <span class="bar__track"><span class="bar__fill" style="width:${(c.count / maxCat) * 100}%"></span></span>
          <span class="num">${c.count}</span></div>`).join('')}
      </div>
    </section>`;
}

/* Admin: activity log */
async function viewAudit(params) {
  const [rows, syncRows] = await Promise.all([api.auditLog(params.entity || ''), api.syncLog()]);
  const entities = Object.keys(DB).filter((k) => k !== 'audit_log');
  const label = (s) => s.replace(/_/g, ' ');
  return `
    <section>
      <div class="section-head section-head--end">
        <select id="audit-filter" aria-label="Filter by table" style="max-width:240px">
          <option value="">Everything</option>${entities.map((e) => `<option value="${e}" ${params.entity === e ? 'selected' : ''}>${label(e)}</option>`).join('')}
        </select>
      </div>
      ${rows.length ? `<div class="table-wrap"><table>
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
        <tbody>${rows.slice(0, 200).map((a) => `<tr>
          <td>${fmtDateTime(a.action_timestamp)}</td>
          <td>${esc(a.actor)}</td>
          <td><span class="badge">${a.action_type === 'INSERT' ? 'Added' : 'Changed'}</span></td>
          <td>${esc(label(a.entity_name))} #${esc(a.entity_id)}</td>
          <td><details><summary>Show</summary>${a.old_value ? `<pre>Before: ${esc(a.old_value)}</pre>` : ''}<pre>After: ${esc(a.new_value)}</pre><pre>IP: ${esc(a.ip_address)}</pre></details></td>
        </tr>`).join('')}</tbody></table></div>`
        : emptyState('No activity yet')}
    </section>
    ${syncRows.length ? `
    <details class="panel">
      <summary>Sent from offline devices (${syncRows.length})</summary>
      <div class="table-wrap" style="margin-top:12px"><table>
        <thead><tr><th>User</th><th>Saved</th><th>Sent</th><th>Status</th></tr></thead>
        <tbody>${syncRows.map((s) => `<tr><td>${esc(fullName(s.user_id))}</td>
          <td>${fmtDateTime(s.queued_at)}</td><td>${fmtDateTime(s.synced_at)}</td><td>${statusBadge(s.sync_status, { synced: 'Sent', failed: 'Failed' })}</td></tr>`).join('')}</tbody></table></div>
    </details>` : ''}`;
}
mounts.audit = (root) => {
  $('#audit-filter', root).addEventListener('change', (e) => go(`audit${e.target.value ? `?entity=${e.target.value}` : ''}`));
};

/* ---------- 8. Modals ---------- */
const modal = () => $('#modal');

const isSheet = () => matchMedia('(max-width: 600px)').matches;
let modalTrigger = null; // the element that opened the modal, so it can grow out of it
let modalLocked = false; // true while the permission check runs as other accounts

function openModal(html, onMount) {
  $('#modal-body').innerHTML = html;
  const dlg = modal();
  if (!dlg.open) {
    dlg.showModal();
    presentModal(dlg);
  } else if (dlg.classList.contains('is-closing')) {
    presentModal(dlg); // reopened mid-dismiss: reverse from where it is now
  }
  onMount?.($('#modal-body'));
}

function closeModal({ velocity = 0 } = {}) {
  const dlg = modal();
  if (modalLocked || !dlg.open || dlg.classList.contains('is-closing')) return;
  dlg.classList.add('is-closing');
  dismissModal(dlg, velocity).then(() => {
    if (dlg.classList.contains('is-closing')) { dlg.close(); resetModal(dlg); }
  });
}

/** Clear motion state once the dialog is closed, however it was closed. */
function resetModal(dlg) {
  dlg.classList.remove('is-closing');
  dlg.getAnimations().forEach((a) => a.cancel());
  dlg.style.transform = '';
  dlg.style.transformOrigin = '';
}

/** Read what's on screen right now, then cancel running animations. */
function presentationState(el) {
  const cs = getComputedStyle(el);
  const state = { transform: cs.transform, opacity: cs.opacity };
  el.getAnimations().forEach((a) => a.cancel());
  return state;
}

/** Point the dialog's transform-origin at the trigger so it scales from there. */
function anchorToTrigger(dlg) {
  if (!modalTrigger?.isConnected) return false;
  const t = modalTrigger.getBoundingClientRect();
  const d = dlg.getBoundingClientRect();
  if (!t.width && !t.height) return false;
  dlg.style.transformOrigin = `${t.left + t.width / 2 - d.left}px ${t.top + t.height / 2 - d.top}px`;
  return true;
}

function presentModal(dlg) {
  const interrupted = dlg.getAnimations().length > 0;
  const from = presentationState(dlg);
  dlg.classList.remove('is-closing');

  if (prefersReducedMotion()) {
    dlg.animate([{ opacity: interrupted ? from.opacity : 0 }, { opacity: 1 }], { duration: 200, easing: 'ease-out' });
    return;
  }
  if (isSheet()) {
    const s = spring({ response: 0.4 });
    dlg.style.transformOrigin = '';
    dlg.animate([{ transform: interrupted ? from.transform : 'translateY(100%)' }, { transform: 'none' }], s);
    return;
  }
  if (!interrupted) anchorToTrigger(dlg);
  const s = spring({ response: 0.4 });
  dlg.animate([{ transform: interrupted ? from.transform : 'scale(.4)' }, { transform: 'none' }], s);
  dlg.animate([{ opacity: interrupted ? from.opacity : 0, filter: interrupted ? 'none' : 'blur(6px)' }, { opacity: 1, filter: 'none' }], { duration: 220, easing: 'ease-out' });
}

/** Exit along the path it came in on. Resolves when it's out of sight. */
function dismissModal(dlg, velocity) {
  const from = presentationState(dlg);
  let anim;
  if (prefersReducedMotion()) {
    anim = dlg.animate([{ opacity: from.opacity }, { opacity: 0 }], { duration: 180, easing: 'ease-in', fill: 'forwards' });
  } else if (isSheet()) {
    const y = new DOMMatrixReadOnly(from.transform === 'none' ? undefined : from.transform).m42;
    const h = dlg.offsetHeight;
    const s = spring({ response: 0.3, velocity: relativeVelocity(velocity, y, h) });
    anim = dlg.animate([{ transform: from.transform }, { transform: `translateY(${h}px)` }], { ...s, fill: 'forwards' });
    // The spring's tail is invisible once the sheet is off screen
    return Promise.race([anim.finished, new Promise((r) => setTimeout(r, Math.min(s.duration, 360)))]).catch(() => {});
  } else {
    anchorToTrigger(dlg);
    const s = spring({ response: 0.3 });
    dlg.animate([{ transform: from.transform }, { transform: 'scale(.4)' }], { ...s, fill: 'forwards' });
    anim = dlg.animate([{ opacity: from.opacity }, { opacity: 0 }], { duration: 160, easing: 'ease-in', fill: 'forwards' });
  }
  return anim.finished.catch(() => {});
}

/**
 * On phones the modal is a bottom sheet: drag the grabber or header down to
 * dismiss. Tracks 1:1 from where it was grabbed, rubber-bands upward, and
 * decides on release from the projected landing point and the flick's speed.
 */
function bindSheetDrag(dlg) {
  let drag = null;
  dlg.addEventListener('pointerdown', (e) => {
    if (modalLocked || !isSheet() || prefersReducedMotion() || !e.target.closest('.modal__grabber, .modal__head')) return;
    if (e.target.closest('button, a, input, select, textarea')) return;
    const from = presentationState(dlg); // grab it mid-flight if it's still moving
    const y = new DOMMatrixReadOnly(from.transform === 'none' ? undefined : from.transform).m42;
    dlg.classList.remove('is-closing');
    dlg.style.transform = `translateY(${y}px)`;
    drag = { id: e.pointerId, grab: e.clientY - y, h: dlg.offsetHeight, vt: velocityTracker(), y };
    dlg.setPointerCapture(e.pointerId);
  });
  dlg.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const raw = e.clientY - drag.grab;
    drag.y = raw < 0 ? rubberband(raw, drag.h) : raw;
    drag.vt.add(e.clientY);
    dlg.style.transform = `translateY(${drag.y}px)`;
  });
  // Releasing a drag over the dialog would otherwise count as a backdrop click
  let moved = false;
  dlg.addEventListener('click', (e) => { if (moved) { moved = false; e.stopImmediatePropagation(); } }, true);
  const end = (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { y, h, vt } = drag;
    drag = null;
    moved = Math.abs(y) > 3;
    const v = vt.get();
    dlg.getBoundingClientRect();
    if (y + project(v) > h * 0.5 && v >= -50) {
      dlg.classList.add('is-closing');
      dismissModal(dlg, Math.max(v, 0)).then(() => {
        if (dlg.classList.contains('is-closing')) { dlg.close(); resetModal(dlg); }
      });
    } else {
      const s = spring({ response: 0.4, velocity: relativeVelocity(v, y, 0) });
      dlg.animate([{ transform: `translateY(${y}px)` }, { transform: 'none' }], s);
      dlg.style.transform = '';
    }
  };
  dlg.addEventListener('pointerup', end);
  dlg.addEventListener('pointercancel', end);
}

const modalHead = (title, sub = '') => `
  <div class="modal__grabber" aria-hidden="true"></div>
  <div class="modal__head">
    <div><h2 id="modal-title">${esc(title)}</h2>${sub ? `<p class="muted small">${sub}</p>` : ''}</div>
    <button type="button" class="icon-btn" data-action="close-modal" aria-label="Close">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>`;

async function openItem(id) {
  let item;
  try { item = await api.item(id); } catch (err) { toast(err.message, 'error'); return; }

  const me = Session.user.user_id;
  const isFinder = item.reporter_id === me;
  const myClaim = activeClaimOn(item.report_id, me);
  const myPending = myClaim?.claim_status === 'pending';
  const claimable = item.report_type === 'found' && ['in_custody', 'claim_pending'].includes(item.item_status) && !isFinder && can('claim');
  // Matches in both directions: this found item may be one of mine, or this lost report of mine may have been found
  const matches = userMatches(me);
  const mayBeMine = item.report_type === 'found' && !myClaim ? matches.find((x) => x.found.report_id === item.report_id) : null;
  const foundForMine = item.report_type === 'lost' && isFinder ? matches.filter((x) => x.lost.report_id === item.report_id) : [];
  const where = STATUS_WHERE[item.item_status];

  const seeClaim = '<button type="button" class="btn btn--secondary" data-action="go" data-to="mine?tab=claims">See your claim</button>';
  let action = '';
  if (myClaim?.claim_status === 'approved') {
    action = `<p class="modal__hint small">Ready for pickup. Bring your school ID to ${officeFact('pickup')}.</p>${seeClaim}`;
  } else if (claimable && myPending) {
    action = `<p class="modal__hint small">The office is checking your answers${officeFact('reviewTime') ? `, usually within ${officeFact('reviewTime')}` : ''}. You’ll get a message in your Inbox.</p>${seeClaim}`;
  } else if (claimable) {
    action = `<p class="modal__hint small">Next, you’ll answer a few questions only the owner would know, so the office can confirm it’s yours.</p>
      <button class="btn" data-action="start-claim" data-id="${item.report_id}">This is mine</button>`;
  }
  else if (isFinder && item.report_type === 'found') action = '<p class="note">You turned this item in.</p>';
  else if (item.item_status === 'pending_surrender') action = "<p class=\"note\">Not in storage yet. Check back soon.</p>";

  const showPrivate = item.distinguishing_marks !== undefined;
  openModal(`
    ${modalHead(item.item_name, esc(item.category))}
    ${item.photos.length ? `<div class="detail-photos">${item.photos.map((p) => `<img src="${safeImg(p.file_path)}" alt="Photo of ${esc(item.item_name)}">`).join('')}</div>` : ''}
    ${mayBeMine ? `<p class="note note--match">This may be your <b>${esc(mayBeMine.lost.item_name)}</b>. If it is, choose “This is mine” and answer a few questions about it.</p>` : ''}
    <dl class="facts">
      <dt>Status</dt><dd class="facts__status">${myClaim ? claimBadge(myClaim.claim_status) : statusBadge(item.item_status)}${where ? `<span class="muted small">${esc(where)}</span>` : ''}</dd>
      ${foundForMine.length ? `<dt>Possible match</dt><dd class="facts__matches">${foundForMine.map((x) => miniTag(x.found)).join('')}</dd>` : ''}
      <dt>${item.report_type === 'lost' ? 'Lost in' : 'Found in'}</dt><dd>${esc(item.building)}</dd>
      ${item.location_details ? `<dt>Exact spot</dt><dd>${esc(item.location_details)}</dd>` : ''}
      <dt>Date</dt><dd>${fmtDate(item.date_occurred)}</dd>
      <dt>Description</dt><dd>${esc(item.item_description || '—')}</dd>
      ${item.reporter ? `<dt>Reported by</dt><dd>${esc(item.reporter)}</dd>` : ''}
      ${item.custody ? `<dt>Storage</dt><dd>${esc(item.custody.storage_location)}, until ${fmtDate(item.custody.retention_deadline)}</dd>` : ''}
    </dl>
    ${showPrivate ? `<div class="private"><b>Hidden details</b>${can('seePrivate') ? '' : ' <span class="optional">only you and the custodians can see this</span>'}<br>${esc(item.distinguishing_marks || 'None')}
      ${item.questions.length && item.questions[0].expected_answer !== undefined ? `<br><br><b>Security questions</b><br>${item.questions.map((q) => `${esc(q.question_text)} <span class="muted">(${esc(q.expected_answer)})</span>`).join('<br>')}` : ''}</div>` : ''}
    <div class="modal__foot">${action}</div>`);
}

function startClaim(id) {
  const item = reportView(find('item_report', id));
  openModal(`
    ${modalHead(`Claim: ${item.item_name}`, 'Answer these to show it\'s yours.')}
    <form id="claim-form" class="stack" novalidate>
      ${item.questions.map((q) => `
        <label class="field"><span class="field__label">${esc(q.question_text)}${q.is_required ? '' : ' <span class="optional">optional</span>'}</span>
          <input type="text" name="answer-${q.question_id}" maxlength="120" ${q.is_required ? 'required' : ''}></label>`).join('')}
      <label class="field"><span class="field__label">How did you lose it?</span>
        <textarea name="statement" maxlength="1500" required placeholder="Where and when, and anything else that helps"></textarea>
        <span class="field__hint">At least 30 characters.</span></label>
      <label class="field"><span class="field__label">Proof <span class="optional">optional</span></span>
        <input type="file" name="proofs" accept="image/png,image/jpeg,image/webp" multiple>
        <span class="field__hint">e.g. an old photo of you with it</span>
        <span class="photo-previews" id="proof-previews"></span></label>
      <label class="check small"><input type="checkbox" name="truthful" required>
        <span>This item is mine.</span></label>
      <div class="modal__foot">
        <button type="button" class="btn btn--secondary" data-action="close-modal">Cancel</button>
        <button type="submit" class="btn" id="claim-submit">Send claim</button>
      </div>
    </form>`, (root) => {
    const form = $('#claim-form', root);
    // Mirrors api.fileClaim: required answers, a 30-character explanation, and the declaration
    const answerRules = Object.fromEntries(item.questions.filter((q) => q.is_required)
      .map((q) => [`answer-${q.question_id}`, (val) => (val ? '' : 'Answer this question.')]));
    const v = wireValidation(form, {
      ...answerRules,
      statement: (val) => (val.length >= 30 ? '' : `Tell the office a little more: at least 30 characters (${val.length} so far).`),
      truthful: (checked) => (checked ? '' : 'Tick this box to confirm the item is yours.'),
    });
    const getProofs = wirePhotoInput(form.proofs, $('#proof-previews', root), (message) => v.setError('proofs', message));
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!v.validateAll()) return;
      const answers = {};
      item.questions.forEach((q) => { answers[q.question_id] = form[`answer-${q.question_id}`].value; });
      await withBusy($('#claim-submit', form), async () => {
        await api.fileClaim(id, { answers, statement: form.statement.value, proofs: getProofs() });
        closeModal();
        toast("Claim sent. We'll let you know.", 'success');
        go('mine?tab=claims');
      });
    });
  });
}

function openReceive(id) {
  const item = reportView(find('item_report', id));
  openModal(`
    ${modalHead(`Receive: ${item.item_name}`, `From ${esc(item.reporter)}`)}
    <form id="receive-form" class="stack" novalidate>
      ${can('seePrivate') ? `<div class="private"><b>Hidden details</b><br>${esc(item.distinguishing_marks || 'None given.')}</div>` : ''}
      <div class="modal__foot">
        <button type="button" class="btn btn--secondary" data-action="close-modal">Cancel</button>
        <button type="submit" class="btn" id="receive-submit">Receive into storage</button>
      </div>
    </form>`, (root) => {
    const form = $('#receive-form', root);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      await withBusy($('#receive-submit', form), async () => {
        await api.receiveItem(id);
        closeModal();
        toast('Received into storage.', 'success');
        refresh();
      });
    });
  });
}

function signaturePad(canvas) {
  const ctx = canvas.getContext('2d');
  let drawing = false;
  let empty = true;
  const resize = () => {
    const ratio = window.devicePixelRatio || 1;
    const { width, height } = canvas.getBoundingClientRect();
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#1E1B16'; // ink, on the always-white pad
    empty = true;
  };
  const point = (e) => {
    const r = canvas.getBoundingClientRect();
    return [e.clientX - r.left, e.clientY - r.top];
  };
  canvas.addEventListener('pointerdown', (e) => {
    drawing = true;
    canvas.setPointerCapture(e.pointerId);
    ctx.beginPath();
    ctx.moveTo(...point(e));
  });
  canvas.addEventListener('pointermove', (e) => {
    if (!drawing) return;
    ctx.lineTo(...point(e));
    ctx.stroke();
    empty = false;
  });
  const stop = () => { drawing = false; };
  canvas.addEventListener('pointerup', stop);
  canvas.addEventListener('pointercancel', stop);
  resize();
  return {
    clear: () => { ctx.clearRect(0, 0, canvas.width, canvas.height); empty = true; },
    isEmpty: () => empty,
    toDataUrl: () => canvas.toDataURL('image/png'),
  };
}

function openRelease(claimId) {
  const claim = find('claim', claimId);
  const claimant = find('user', claim.claimant_id);
  const item = reportView(find('item_report', claim.report_id));
  openModal(`
    ${modalHead(`Release: ${item.item_name}`, esc(item.custody?.storage_location ?? '—'))}
    <form id="release-form" class="stack" novalidate>
      <div class="grid-3">
        <label class="field" style="grid-column: span 2"><span class="field__label">Claimant's full name</span>
          <input type="text" name="full_name" required maxlength="120" value="${esc(`${claimant.first_name} ${claimant.last_name}`)}"></label>
        <label class="field"><span class="field__label">Age</span><input type="number" name="age" min="10" max="100" required></label>
      </div>
      <label class="field"><span class="field__label">School ID number</span>
        <input type="text" name="school_id" required maxlength="30" value="${esc(claimant.school_id_no)}"></label>
      <label class="check"><input type="checkbox" name="id_checked" required><span>I checked their school ID in person.</span></label>
      <div class="field">
        <span class="field__label" id="sigpad-label">Signature</span>
        <canvas class="sigpad" id="sigpad" data-name="signature" data-required tabindex="0" role="img" aria-labelledby="sigpad-label" aria-describedby="sigpad-hint"></canvas>
        <span class="field__hint" id="sigpad-hint">The claimant signs here with a finger, stylus or mouse.</span>
        <button type="button" class="btn btn--secondary btn--small" id="sig-clear" style="justify-self:start">Clear</button>
      </div>
      <div class="modal__foot">
        <button type="button" class="btn btn--secondary" data-action="close-modal">Cancel</button>
        <button type="submit" class="btn btn--success" id="release-submit">Release item</button>
      </div>
    </form>`, (root) => {
    const form = $('#release-form', root);
    const canvas = $('#sigpad', root);
    const pad = signaturePad(canvas);
    // Mirrors api.releaseItem, so nothing is refused only after the claimant has signed
    const v = wireValidation(form, {
      full_name: (val) => (val.length >= 3 ? '' : "Enter the claimant's full name."),
      age: (val) => (Number.isInteger(Number(val)) && Number(val) >= 10 && Number(val) <= 100 ? '' : 'Enter an age from 10 to 100.'),
      school_id: (val) => (val ? '' : 'Enter the school ID number you checked.'),
      id_checked: (checked) => (checked ? '' : 'Confirm you checked their school ID in person.'),
      signature: () => (pad.isEmpty() ? 'Ask the claimant to sign here.' : ''),
    });
    // A finished stroke clears a "sign here" error straight away
    canvas.addEventListener('pointerup', () => { if (canvas.getAttribute('aria-invalid') === 'true') v.check(canvas); });
    $('#sig-clear', root).addEventListener('click', pad.clear);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!v.validateAll()) return;
      await withBusy($('#release-submit', form), async () => {
        await api.releaseItem(claimId, {
          full_name: form.full_name.value,
          age: form.age.value,
          school_id: form.school_id.value,
          id_checked: form.id_checked.checked,
          signature: pad.isEmpty() ? '' : pad.toDataUrl(),
        });
        closeModal();
        toast(`"${item.item_name}" released.`, 'success');
        refresh();
      });
    });
  });
}

/* ---------- 9. Global events and boot ---------- */
/* ---------- Theme: light (Airbnb) / dark (Framer, navy) ---------- */
const THEME_KEY = 'ifind-theme';
const currentTheme = () => document.documentElement.dataset.theme || 'dark';

function applyTheme(theme) {
  document.documentElement.dataset.theme = theme;
  const meta = $('meta[name="theme-color"]');
  if (meta) meta.content = theme === 'light' ? '#FAF7F0' : '#13110E';
  $$('.theme-toggle').forEach((btn) => {
    btn.setAttribute('aria-label', theme === 'light' ? 'Switch to dark theme' : 'Switch to light theme');
  });
}

/** Cross-fade between themes instead of an abrupt brightness jump. */
function setTheme(theme, { save = true } = {}) {
  if (save) { try { localStorage.setItem(THEME_KEY, theme); } catch { /* private mode: still switch */ } }
  if (theme === currentTheme()) return;
  if (document.startViewTransition && !prefersReducedMotion()) document.startViewTransition(() => applyTheme(theme));
  else applyTheme(theme);
}

function bindTheme() {
  applyTheme(currentTheme());
  // Follow the device setting until the person picks a theme themselves
  matchMedia('(prefers-color-scheme: light)').addEventListener('change', (e) => {
    let saved = null;
    try { saved = localStorage.getItem(THEME_KEY); } catch { /* ignore */ }
    if (!saved) setTheme(e.matches ? 'light' : 'dark', { save: false });
  });
}

const ACTIONS = {
  'toggle-theme': () => setTheme(currentTheme() === 'light' ? 'dark' : 'light'),
  'demo-login': (el) => { if (modal().open) closeModal(); return signIn(el.dataset.email, el); },
  'switch-account': () => {
    closeMenu();
    openModal(`<h2>Switch demo account</h2><div class="demo-accounts__list">${demoCards(Session.user.user_id)}</div>`);
  },
  'sign-out': signOut,
  'check-permissions': (el) => withBusy(el, async () => {
    closeMenu();
    // The check signs in as each demo account, so keep the page inert and the modal open until it's done
    openModal('<h2>Checking permissions…</h2>');
    modalLocked = true;
    let result;
    try { result = await runPermissionCheck(); } finally { modalLocked = false; }
    const { passed, failed } = result;
    openModal(`<h2>${passed} passed</h2>${failed.length
      ? `<ul>${failed.map((f) => `<li>${esc(f)}</li>`).join('')}</ul>`
      : '<p>Every role is limited to its job.</p>'}`);
  }),
  'open-menu': openMenu,
  'close-menu': closeMenu,
  'close-modal': closeModal,
  nav: (el) => go(el.dataset.to),
  go: (el) => { closeModal(); go(el.dataset.to); },
  // Routing lives in the URL hash, so the skip link moves focus instead of following its href
  'skip-to-content': () => { const view = $('#view'); view.focus(); view.scrollIntoView({ block: 'start' }); },
  'open-item': (el) => openItem(Number(el.dataset.id)),
  'start-claim': (el) => startClaim(Number(el.dataset.id)),
  'add-question': () => {
    const list = $('#question-list');
    if ($$('.question-row', list).length >= 3) { toast('You can add up to 3 questions.', 'warn'); return; }
    list.insertAdjacentHTML('beforeend', questionRow());
  },
  'remove-question': (el) => {
    const rows = $$('.question-row');
    if (rows.length > 1) el.closest('.question-row').remove();
    else $$('input', rows[0]).forEach((i) => { i.value = ''; });
  },
  'sync-now': (el) => withBusy(el, () => syncBuffer()),
  'read-all': (el) => withBusy(el, async () => {
    const ids = DB.notification.filter((n) => n.user_id === Session.user.user_id && !n.is_read).map((n) => n.notification_id);
    await api.markRead(ids);
    refresh();
  }),
  'open-notif': async (el) => {
    const id = Number(el.dataset.id);
    if (el.classList.contains('is-unread') && !isOffline()) {
      await api.markRead([id]).catch(() => {});
      el.classList.remove('is-unread');
      renderNav();
    }
    if (el.dataset.report) openItem(Number(el.dataset.report));
    else if (el.dataset.claim) {
      if (can('reviewClaims') && find('claim', el.dataset.claim)?.claim_status === 'pending') go('claims');
      else go(can('myItems') ? 'mine?tab=claims' : 'release');
    }
  },
  receive: (el) => openReceive(Number(el.dataset.id)),
  review: (el) => withBusy(el, async () => {
    const id = Number(el.dataset.id);
    const note = $(`#remarks-${id}`);
    // A rejection needs a reason the claimant can read; say so on the note itself
    if (el.dataset.decision === 'rejected' && note.value.trim().length < 5) {
      fieldError(note, 'Add a short reason so the claimant knows why (at least 5 characters).');
      note.addEventListener('input', () => { if (note.value.trim().length >= 5) fieldError(note, ''); });
      note.focus();
      return;
    }
    fieldError(note, '');
    await api.reviewClaim(id, el.dataset.decision, note.value);
    toast(el.dataset.decision === 'approved' ? 'Approved.' : 'Rejected.', 'success');
    refresh();
  }),
  release: (el) => openRelease(Number(el.dataset.id)),
  match: (el) => withBusy(el, async () => {
    await api.setMatch(Number(el.dataset.id), el.dataset.status);
    toast(el.dataset.status === 'confirmed' ? 'Owner notified.' : 'Removed.', 'success');
    refresh();
  }),
  dispose: (el) => {
    // eslint-disable-next-line no-alert
    if (!confirm('Approve disposal of this item?')) return undefined;
    return withBusy(el, async () => {
      const step = await api.approveDisposal(Number(el.dataset.id));
      toast(step === 'final' ? 'Item disposed.' : 'Approved. Waiting for a second approver.', 'success');
      refresh();
    });
  },
};

function bindGlobalEvents() {
  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-action]');
    if (!el || !ACTIONS[el.dataset.action]) return;
    e.preventDefault();
    ACTIONS[el.dataset.action](el, e);
  });

  // Keyboard support for list rows acting as buttons
  document.addEventListener('keydown', (e) => {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[role="button"][data-action]')) {
      e.preventDefault();
      e.target.click();
    }
    if (e.key === 'Escape') {
      // Chrome closes a dialog on a repeated Escape even when its cancel event is prevented
      if (modalLocked) e.preventDefault();
      closeMenu();
    }
  });

  // Close modal when clicking the backdrop
  modal().addEventListener('click', (e) => { if (e.target === modal()) closeModal(); });
  // Escape gets the same animated exit as every other way out
  modal().addEventListener('cancel', (e) => { e.preventDefault(); closeModal(); });
  modal().addEventListener('close', () => { if (!modal().open) resetModal(modal()); });
  bindSheetDrag(modal());
  bindDrawerSwipe();
  bindTheme();

  // Remember what opened a modal, so it can grow out of it and return there
  const noteTrigger = (e) => {
    const el = e.target.closest?.('button, a, [role="button"], .tag');
    if (el && !modal().contains(el)) modalTrigger = el;
  };
  document.addEventListener('pointerdown', noteTrigger, true);
  document.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') noteTrigger(e); }, true);

  // Scroll edge: the topbar only shows a divider once content is under it
  const topbar = $('.topbar');
  const onScroll = () => topbar.classList.toggle('is-scrolled', window.scrollY > 2);
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  const loginForm = $('#login-form');
  const loginCheck = wireValidation(loginForm, {
    email: (val) => (!val ? 'Enter your QCU email address.'
      : /^[^\s@]+@qcu\.edu\.ph$/i.test(val) ? '' : 'Use your @qcu.edu.ph email address, for example yourname@qcu.edu.ph.'),
  }, { summary: false, markers: false });
  loginForm.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!loginCheck.validateAll()) return;
    signIn(e.target.email.value, e.submitter);
  });

  if (typeof runPermissionCheck === 'undefined') $('[data-action="check-permissions"]')?.setAttribute('hidden', '');
  $('#simulate-offline')?.addEventListener('change', (e) => {
    Net.simulatedOffline = e.target.checked;
    updateConnectionUi();
    if (!isOffline()) syncBuffer({ quiet: true });
    refresh();
  });

  window.addEventListener('online', () => { updateConnectionUi(); toast('Back online.'); syncBuffer({ quiet: true }); });
  window.addEventListener('offline', () => { updateConnectionUi(); toast('You\'re offline.', 'warn'); });
  window.addEventListener('hashchange', render);
}

function boot() {
  loadData();
  Session.restore();
  bindGlobalEvents();
  IntakeBuffer.open();
  render();
}

document.addEventListener('DOMContentLoaded', boot);
