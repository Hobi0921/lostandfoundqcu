/* ==========================================================
   iFind QCU | demo-data.js
   TESTING BUILD ONLY. Sample accounts, items, and claims.
   The draft build leaves this file out.

   Account IDs:
   1 Ryan Laxamana           Student
   2 Loa Candaza             Student
   3 Kasther Troi Segarra    Custodian
   4 Christien Jimenez       Custodian
   5 Jellica Fontanilla      Security Guard
   6 Reese Labuni            Administrator

   Building IDs: 1 Bautista, 2 New Academic, 3 Belmonte,
   4 Open Grounds (OG), 5 Admin, 6 Korphil
   ========================================================== */
'use strict';

/** Walkthrough order for the sign-in cards: [email, tip]. */
// eslint-disable-next-line no-unused-vars
const DEMO_GUIDE = [
  ['ryan.laxamana@qcu.edu.ph', 'Has a flash drive claim being checked and a possible match for a lost green tumbler.'],
  ['kasther.segarra@qcu.edu.ph', "Review Ryan's flash drive claim. Give the first disposal approval for the gray hoodie."],
  ['christien.jimenez@qcu.edu.ph', 'Give the second disposal approval. It needs a different custodian.'],
  ['loa.candaza@qcu.edu.ph', 'A motorcycle key claim is ready for pickup.'],
  ['jellica.fontanilla@qcu.edu.ph', "Receive the QCU ID turnover. Release Loa's motorcycle key."],
  ['reese.labuni@qcu.edu.ph', 'See every action in the activity log.'],
];

// eslint-disable-next-line no-unused-vars
function seedDemoData() {
  const u = (role_id, email, school_id_no, last_name, first_name, department) => insert('user', {
    role_id, institutional_email: email, school_id_no, last_name, first_name, department,
    contact_no: '09170000000', account_status: 'active', date_registered: daysAgo(200),
  });
  u(1, 'ryan.laxamana@qcu.edu.ph', '23-1234', 'Laxamana', 'Ryan', 'BSIT');
  u(1, 'loa.candaza@qcu.edu.ph', '22-0456', 'Candaza', 'Loa', 'BS Entrepreneurship');
  u(3, 'kasther.segarra@qcu.edu.ph', 'EMP-0107', 'Segarra', 'Kasther Troi', 'Office of Student Affairs');
  u(3, 'christien.jimenez@qcu.edu.ph', 'EMP-0112', 'Jimenez', 'Christien', 'Office of Student Affairs');
  u(4, 'jellica.fontanilla@qcu.edu.ph', 'EMP-0230', 'Fontanilla', 'Jellica', 'Security Office');
  u(5, 'reese.labuni@qcu.edu.ph', 'EMP-0001', 'Labuni', 'Reese', 'MIS Office');

  const report = (reporter_id, report_type, category_id, location_id, item_name, item_description, distinguishing_marks, ago, item_status, location_details = '') => insert('item_report', {
    reporter_id, category_id, location_id, location_details, report_type, item_name, item_description, distinguishing_marks,
    date_occurred: daysAgo(ago), date_reported: daysAgo(ago), item_status, is_archived: false,
  });
  const q = (report_id, question_text, expected_answer) => insert('verification_question', { report_id, question_text, expected_answer, is_required: true });
  const custody = (report_id, received_by, ago, category_id, status = 'retained') => insert('custody_record', {
    report_id, received_by, storage_location: CONFIG.office.storage, date_deposited: daysAgo(ago),
    retention_deadline: addDays(daysAgo(ago), retentionFor(category_id)),
    disposal_status: status, approved_by_one: null, approved_by_two: null, date_disposed: null,
  });

  // Found items: all turned in by office staff, so both students can claim them
  const r1 = report(5, 'found', 9, 3, 'Black folding umbrella', 'Compact black umbrella with a curved handle.', 'Initials K.M. written on the strap. One rib is bent.', 3, 'in_custody', '2nd floor hallway, beside the stairs');
  q(r1.report_id, 'What initials are written on the strap?', 'KM');
  custody(r1.report_id, 3, 3, 9);

  const r2 = report(4, 'found', 1, 2, 'Casio scientific calculator', 'Gray Casio calculator left on a desk after class.', 'Battery cover is held with clear tape. Name sticker scratched off.', 5, 'in_custody', 'Room 304, front row desk');
  q(r2.report_id, 'What is holding the battery cover in place?', 'tape');
  custody(r2.report_id, 3, 5, 1);

  const r3 = report(5, 'found', 2, 4, 'QCU ID with blue lanyard', 'Student ID on a blue lanyard, found on a bench.', 'Name on ID: Mark Santos.', 1, 'pending_surrender', 'Bench near the flagpole');
  q(r3.report_id, 'Whose name is printed on the ID?', 'Mark Santos');

  const r4 = report(5, 'found', 5, 1, 'Gray hoodie', 'Plain gray pullover hoodie, size L.', '"Batch 2025" printed on the back.', 70, 'in_custody', 'Ground floor lobby');
  q(r4.report_id, 'What is printed on the back?', 'Batch 2025');
  custody(r4.report_id, 5, 70, 5);

  const r5 = report(4, 'found', 7, 3, 'Green stainless tumbler', 'Green stainless steel tumbler, about 900 mL.', 'Cat sticker near the bottom. Dent on the lid.', 2, 'in_custody', 'Room 201, under the teacher\'s table');
  q(r5.report_id, 'What sticker is on the tumbler?', 'cat');
  custody(r5.report_id, 4, 2, 7);

  const r6 = report(3, 'found', 1, 2, 'USB flash drive', 'Small black USB flash drive left in a computer lab port.', 'SanDisk 32 GB. Has a folder named "CC105 Project".', 8, 'claim_pending', 'Computer lab, 4th floor, PC 12');
  const q6a = q(r6.report_id, 'What brand is the flash drive?', 'SanDisk');
  const q6b = q(r6.report_id, 'Name one folder saved on it.', 'CC105 Project');
  custody(r6.report_id, 3, 8, 1);

  const r7 = report(5, 'found', 6, 4, 'Motorcycle key with red keychain', 'Single motorcycle key on a red rubber keychain.', 'Keychain says "Ride safe". Honda key.', 12, 'awaiting_release', 'Near the motorcycle parking');
  const q7 = q(r7.report_id, 'What does the keychain say?', 'Ride safe');
  custody(r7.report_id, 5, 12, 6);

  const r8 = report(3, 'found', 8, 5, 'Brown leather wallet', 'Brown bifold wallet, no cash inside.', 'Contains a library card.', 25, 'returned', 'Registrar waiting area');
  custody(r8.report_id, 3, 25, 8, 'released');

  // Lost reports
  const l1 = report(1, 'lost', 7, 3, 'Green tumbler', 'Green stainless tumbler, left somewhere in Belmonte.', 'Has a cat sticker and a dented lid.', 2, 'open', 'One of the 2nd floor classrooms');
  report(2, 'lost', 1, 4, 'Wireless earbuds case', 'White earbuds charging case, probably dropped at the OG.', 'Small scratch on the hinge.', 4, 'open');

  insert('match_suggestion', { lost_report_id: l1.report_id, found_report_id: r5.report_id, match_score: 0.82, match_status: 'suggested', generated_at: daysAgo(2) });

  // Claims
  const c1 = insert('claim', {
    report_id: r6.report_id, claimant_id: 1, date_filed: daysAgo(1), claim_status: 'pending',
    ownership_statement: 'I used this flash drive for our CC105 group project. I left it plugged in during our lab session on Tuesday.',
    reviewed_by: null, date_reviewed: null, admin_remarks: null,
  });
  insert('claim_answer', { claim_id: c1.claim_id, question_id: q6a.question_id, submitted_answer: 'Sandisk', is_correct: true });
  insert('claim_answer', { claim_id: c1.claim_id, question_id: q6b.question_id, submitted_answer: 'CC105 files', is_correct: false });

  const c2 = insert('claim', {
    report_id: r7.report_id, claimant_id: 2, date_filed: daysAgo(3), claim_status: 'approved',
    ownership_statement: 'This is the key to my motorcycle. The keychain was a gift from my brother.',
    reviewed_by: 3, date_reviewed: daysAgo(1), admin_remarks: 'Answer matches. Bring your school ID at pickup.',
  });
  insert('claim_answer', { claim_id: c2.claim_id, question_id: q7.question_id, submitted_answer: 'Ride safe', is_correct: true });

  const c3 = insert('claim', {
    report_id: r8.report_id, claimant_id: 1, date_filed: daysAgo(22), claim_status: 'released',
    ownership_statement: 'My wallet. It has my library card inside.', reviewed_by: 3, date_reviewed: daysAgo(21), admin_remarks: 'Verified.',
  });
  insert('retrieval_log', {
    claim_id: c3.claim_id, released_by: 3, claimant_full_name: 'Ryan Laxamana', claimant_age: 20,
    claimant_school_id: '23-1234', digital_signature: '', date_released: daysAgo(20),
  });

  // Notifications
  const n = (user_id, notif_type, message, ago, extra = {}) => insert('notification', {
    user_id, report_id: null, claim_id: null, notif_type, channel: 'in_app', message, is_read: false, date_sent: daysAgo(ago), ...extra,
  });
  n(1, 'match', 'A found item may match your lost "Green tumbler". Open Browse found items to take a look.', 2, { report_id: r5.report_id });
  n(1, 'claim', 'Your claim for "USB flash drive" was received and is in review.', 1, { claim_id: c1.claim_id });
  n(2, 'claim', 'Your claim for "Motorcycle key with red keychain" was approved. Pick it up from the guard on duty at the New Academic Building. Bring your school ID.', 1, { claim_id: c2.claim_id, channel: 'email' });
  [3, 4].forEach((id) => n(id, 'claim', 'New claim to review: "USB flash drive".', 1, { claim_id: c1.claim_id }));
  [3, 4, 5].forEach((id) => n(id, 'turnover', 'A found "QCU ID with blue lanyard" was reported. Expect a turnover.', 1, { report_id: r3.report_id }));

}

/**
 * "Check permissions" (Testing tools). Calls api methods as each demo role and
 * confirms blocked ones reject with the permission error, allowed ones resolve.
 */
// eslint-disable-next-line no-unused-vars
async function runPermissionCheck() {
  if (isOffline()) return { passed: 0, failed: ['Go online first: the check needs the connection.'] };
  const DENIED = "Your account doesn't have permission to do that.";
  const byName = (table, key, name) => DB[table].find((r) => r[key] === name);
  const reportId = (name) => byName('item_report', 'item_name', name).report_id;
  const custodyId = (name) => DB.custody_record.find((c) => c.report_id === reportId(name)).custody_id;
  const claimId = (name) => DB.claim.find((c) => c.report_id === reportId(name)).claim_id;
  const matchId = DB.match_suggestion.find((m) => m.found_report_id === reportId('Green stainless tumbler')).match_id;
  const umbrella = reportId('Black folding umbrella');
  const key = reportId('Motorcycle key with red keychain');
  const hoodie = custodyId('Gray hoodie');
  const flash = claimId('USB flash drive');
  const keyClaim = claimId('Motorcycle key with red keychain');
  const lostPayload = { report_type: 'lost', category_id: byName('item_category', 'category_name', 'Bags').category_id, location_id: byName('campus_location', 'building_name', 'Open Grounds (OG)').location_id, date_occurred: nowIso(), item_name: 'Test bag' };
  const claimInput = { answers: {}, statement: 'x'.repeat(40), proofs: [] };
  const userId = (role, n = 0) => DB.user.filter((u) => find('role', u.role_id).role_name === role)[n].user_id;

  const ryan = userId(ROLE.STUDENT); const loa = userId(ROLE.STUDENT, 1); const jellica = userId(ROLE.GUARD);
  const kasther = userId(ROLE.CUSTODIAN); const reese = userId(ROLE.ADMIN);
  const blocked = {
    [ryan]: { 'myActivity(Loa)': () => api.myActivity(loa), 'notifications(Loa)': () => api.notifications(loa), 'unreadCount(Loa)': () => api.unreadCount(loa), "item(Loa's lost earbuds case)": () => api.item(reportId('Wireless earbuds case')), 'turnoverQueue()': () => api.turnoverQueue(), 'registry()': () => api.registry(), 'pendingClaims()': () => api.pendingClaims(), 'releaseQueue()': () => api.releaseQueue(), 'matches()': () => api.matches(), 'disposalQueue()': () => api.disposalQueue(), 'hotspots()': () => api.hotspots(), 'consoleCounts()': () => api.consoleCounts(), 'syncLog()': () => api.syncLog(), 'auditLog()': () => api.auditLog(), 'receiveItem(QCU ID)': () => api.receiveItem(reportId('QCU ID with blue lanyard')), 'reviewClaim(flash drive)': () => api.reviewClaim(flash, 'rejected', 'check'), 'releaseItem(motorcycle key)': () => api.releaseItem(keyClaim, {}), 'setMatch(tumbler)': () => api.setMatch(matchId, 'dismissed'), 'approveDisposal(hoodie)': () => api.approveDisposal(hoodie) },
    [jellica]: { 'pendingClaims()': () => api.pendingClaims(), 'matches()': () => api.matches(), 'disposalQueue()': () => api.disposalQueue(), 'reviewClaim(flash drive)': () => api.reviewClaim(flash, 'rejected', 'check'), 'setMatch(tumbler)': () => api.setMatch(matchId, 'dismissed'), 'approveDisposal(hoodie)': () => api.approveDisposal(hoodie), 'auditLog()': () => api.auditLog(), 'fileClaim(umbrella)': () => api.fileClaim(umbrella, claimInput), 'fileReport(lost)': () => api.fileReport(lostPayload), 'syncBuffered(lost)': () => api.syncBuffered({ payload: lostPayload, device_id: 'check', queued_at: nowIso() }) },
    [kasther]: { 'auditLog()': () => api.auditLog(), 'fileClaim(umbrella)': () => api.fileClaim(umbrella, claimInput), 'fileReport(lost)': () => api.fileReport(lostPayload) },
    [reese]: { 'approveDisposal(hoodie)': () => api.approveDisposal(hoodie), 'fileClaim(umbrella)': () => api.fileClaim(umbrella, claimInput), 'fileReport(lost)': () => api.fileReport(lostPayload) },
  };
  const ok = (v) => v !== undefined;
  const allowed = {
    [ryan]: { 'item(umbrella)': [() => api.item(umbrella), (i) => i.distinguishing_marks === undefined && i.custody === null && i.reporter === null && i.reporter_id === undefined], 'item(Green tumbler)': [() => api.item(reportId('Green tumbler')), (i) => i.distinguishing_marks !== undefined] },
    [jellica]: { 'item(motorcycle key)': [() => api.item(key), (i) => i.distinguishing_marks === undefined && i.questions[0].expected_answer === undefined && i.custody !== null && i.reporter !== null], 'registry()': [() => api.registry(), ok], 'turnoverQueue()': [() => api.turnoverQueue(), ok], 'releaseQueue()': [() => api.releaseQueue(), (q) => q.history.length > 0 && q.history.every((h) => h.item.distinguishing_marks === undefined)], 'hotspots()': [() => api.hotspots(), ok] },
    [kasther]: { 'item(motorcycle key)': [() => api.item(key), (i) => i.questions[0].expected_answer === 'Ride safe'], 'pendingClaims()': [() => api.pendingClaims(), ok] },
    [reese]: { 'auditLog()': [() => api.auditLog(), ok], 'disposalQueue()': [() => api.disposalQueue(), ok] },
  };

  const saved = Session.user;
  const failed = []; let passed = 0;
  const record = (label, good) => (good ? passed++ : failed.push(label));
  try {
    for (const [id, calls] of Object.entries(blocked)) {
      Session.user = find('user', Number(id));
      for (const [call, fn] of Object.entries(calls)) {
        const label = `${Session.user.first_name} (${Session.role}): ${call}`;
        try { await fn(); record(label, false); } catch (err) { record(label, err.message === DENIED); }
      }
    }
    for (const [id, calls] of Object.entries(allowed)) {
      Session.user = find('user', Number(id));
      for (const [call, [fn, check]] of Object.entries(calls)) {
        const label = `${Session.user.first_name} (${Session.role}): ${call}`;
        try { record(label, check(await fn())); } catch (err) { record(`${label} (${err.message})`, false); }
      }
    }
  } finally { Session.user = saved; }
  return { passed, failed };
}
