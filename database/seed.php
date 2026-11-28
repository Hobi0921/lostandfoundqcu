<?php
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/custody.php';

/** Fills the demo accounts and records, as seedDemoData() did in js/demo-data.js. Run after schema.sql. */
function seed(PDO $db): void {
    static $hashes = []; // bcrypt is slow; reuse across the many resets a test run does
    $daysAgo = fn(int $n) => date('Y-m-d H:i:s', time() - $n * 86400);
    $ins = function (string $table, array $row) use ($db): int {
        $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($row)));
        $db->prepare("INSERT INTO `$table` ($cols) VALUES (" . implode(',', array_fill(0, count($row), '?')) . ')')
           ->execute(array_values($row));
        return (int)$db->lastInsertId();
    };

    $db->beginTransaction();
    try {
        $users = [
            [1, 'laxamana.25-9001@qcu.edu.ph', '25-9001', 'Laxamana', 'Ryan', 'BSIT'],
            [1, 'candaza.25-9002@qcu.edu.ph', '25-9002', 'Candaza', 'Loa', 'BS Entrepreneurship'],
            [3, 'k.segarra@qcu.edu.ph', 'EMP-0107', 'Segarra', 'Kasther Troi', 'Office of Student Affairs'],
            [3, 'c.jimenez@qcu.edu.ph', 'EMP-0112', 'Jimenez', 'Christien', 'Office of Student Affairs'],
            [4, 'j.fontanilla@qcu.edu.ph', 'EMP-0230', 'Fontanilla', 'Jellica', 'Security Office'],
            [5, 'r.labuni@qcu.edu.ph', 'EMP-0001', 'Labuni', 'Reese', 'MIS Office'],
        ];
        foreach ($users as [$role, $email, $sid, $last, $first, $dept]) {
            $pw = config()['demo_passwords'][$email] ?? throw new RuntimeException("config.php has no demo password for $email");
            $ins('user', [
                'role_id' => $role, 'institutional_email' => $email, 'password_hash' => $hashes[$pw] ??= password_hash($pw, PASSWORD_DEFAULT),
                'school_id_no' => $sid, 'last_name' => $last, 'first_name' => $first, 'department' => $dept,
                'contact_no' => '09170000000', 'account_status' => 'active', 'date_registered' => $daysAgo(200),
            ]);
        }

        $report = fn($by, $type, $cat, $loc, $name, $desc, $marks, $ago, $status, $details = '') => $ins('item_report', [
            'reporter_id' => $by, 'category_id' => $cat, 'location_id' => $loc, 'location_details' => $details, 'report_type' => $type,
            'item_name' => $name, 'item_description' => $desc, 'distinguishing_marks' => $marks,
            'date_occurred' => $daysAgo($ago), 'date_reported' => $daysAgo($ago), 'item_status' => $status, 'is_archived' => 0,
        ]);
        // Attaches database/seed-photos/<slug>.(jpg|png|webp) to a report if the file exists; skipped silently otherwise.
        $photo = function (int $rid, string $slug) use ($ins): void {
            foreach (['jpg', 'png', 'webp'] as $ext) {
                $src = __DIR__ . "/seed-photos/$slug.$ext";
                if (!is_file($src)) continue;
                $dir = dirname(__DIR__) . '/uploads/items';
                if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Cannot create upload folder.');
                $name = md5($slug) . ".$ext"; // stable name, so repeated resets overwrite instead of piling up files
                copy($src, "$dir/$name");
                $ins('item_photo', ['report_id' => $rid, 'file_path' => "uploads/items/$name"]);
                return;
            }
        };
        $q = fn($rid, $text, $answer) => $ins('verification_question', ['report_id' => $rid, 'question_text' => $text, 'expected_answer' => $answer, 'is_required' => 1]);
        $custody = fn($rid, $by, $ago, $cat, $status = 'retained') => $ins('custody_record', [
            'report_id' => $rid, 'received_by' => $by, 'storage_location' => STORAGE_LOCATION, 'date_deposited' => $daysAgo($ago),
            'retention_deadline' => date('Y-m-d', time() + (retention_for($db, $cat) - $ago) * 86400),
            'disposal_status' => $status, 'approved_by_one' => null, 'approved_by_two' => null, 'date_disposed' => null,
        ]);

        // Found items: all turned in by office staff, so both students can claim them
        $r1 = $report(5, 'found', 9, 3, 'Black folding umbrella', 'Compact black umbrella with a curved handle.', 'Initials K.M. written on the strap. One rib is bent.', 3, 'in_custody', '2nd floor hallway, beside the stairs');
        $photo($r1, 'umbrella');
        $q($r1, 'What initials are written on the strap?', 'KM');
        $custody($r1, 3, 3, 9);

        $r2 = $report(4, 'found', 1, 2, 'Casio scientific calculator', 'Gray Casio calculator left on a desk after class.', 'Battery cover is held with clear tape. Name sticker scratched off.', 5, 'in_custody', 'Room 304, front row desk');
        $photo($r2, 'calculator');
        $q($r2, 'What is holding the battery cover in place?', 'tape');
        $custody($r2, 3, 5, 1);

        $r3 = $report(5, 'found', 2, 4, 'QCU ID with blue lanyard', 'Student ID on a blue lanyard, found on a bench.', 'Name on ID: Mark Santos.', 1, 'pending_surrender', 'Bench near the flagpole');
        $photo($r3, 'id-lanyard');
        $q($r3, 'Whose name is printed on the ID?', 'Mark Santos');

        $r4 = $report(5, 'found', 5, 1, 'Gray hoodie', 'Plain gray pullover hoodie, size L.', '"Batch 2025" printed on the back.', 70, 'in_custody', 'Ground floor lobby');
        $photo($r4, 'hoodie');
        $q($r4, 'What is printed on the back?', 'Batch 2025');
        $custody($r4, 5, 70, 5);

        $r5 = $report(4, 'found', 7, 3, 'Green stainless tumbler', 'Green stainless steel tumbler, about 900 mL.', 'Cat sticker near the bottom. Dent on the lid.', 2, 'in_custody', "Room 201, under the teacher's table");
        $photo($r5, 'tumbler');
        $q($r5, 'What sticker is on the tumbler?', 'cat');
        $custody($r5, 4, 2, 7);

        $r6 = $report(3, 'found', 1, 2, 'USB flash drive', 'Small black USB flash drive left in a computer lab port.', 'SanDisk 32 GB. Has a folder named "CC105 Project".', 8, 'claim_pending', 'Computer lab, 4th floor, PC 12');
        $photo($r6, 'usb');
        $q6a = $q($r6, 'What brand is the flash drive?', 'SanDisk');
        $q6b = $q($r6, 'Name one folder saved on it.', 'CC105 Project');
        $custody($r6, 3, 8, 1);

        $r7 = $report(5, 'found', 6, 4, 'Motorcycle key with red keychain', 'Single motorcycle key on a red rubber keychain.', 'Keychain says "Ride safe". Honda key.', 12, 'awaiting_release', 'Near the motorcycle parking');
        $photo($r7, 'motorcycle-key');
        $q7 = $q($r7, 'What does the keychain say?', 'Ride safe');
        $custody($r7, 5, 12, 6);

        $r8 = $report(3, 'found', 8, 5, 'Brown leather wallet', 'Brown bifold wallet, no cash inside.', 'Contains a library card.', 25, 'returned', 'Registrar waiting area');
        $photo($r8, 'wallet');
        $custody($r8, 3, 25, 8, 'released');

        // Lost reports
        $l1 = $report(1, 'lost', 7, 3, 'Green tumbler', 'Green stainless tumbler, left somewhere in Belmonte.', 'Has a cat sticker and a dented lid.', 2, 'open', 'One of the 2nd floor classrooms');
        $photo($l1, 'lost-tumbler');
        $photo($report(2, 'lost', 1, 4, 'Wireless earbuds case', 'White earbuds charging case, probably dropped at the OG.', 'Small scratch on the hinge.', 4, 'open'), 'lost-earbuds');

        $ins('match_suggestion', ['lost_report_id' => $l1, 'found_report_id' => $r5, 'match_score' => 0.82, 'match_status' => 'suggested', 'generated_at' => $daysAgo(2)]);

        // Claims
        $c1 = $ins('claim', [
            'report_id' => $r6, 'claimant_id' => 1, 'date_filed' => $daysAgo(1), 'claim_status' => 'pending',
            'ownership_statement' => 'I used this flash drive for our CC105 group project. I left it plugged in during our lab session on Tuesday.',
            'reviewed_by' => null, 'date_reviewed' => null, 'admin_remarks' => null,
        ]);
        $ins('claim_answer', ['claim_id' => $c1, 'question_id' => $q6a, 'submitted_answer' => 'Sandisk', 'is_correct' => 1]);
        $ins('claim_answer', ['claim_id' => $c1, 'question_id' => $q6b, 'submitted_answer' => 'CC105 files', 'is_correct' => 0]);

        $c2 = $ins('claim', [
            'report_id' => $r7, 'claimant_id' => 2, 'date_filed' => $daysAgo(3), 'claim_status' => 'approved',
            'ownership_statement' => 'This is the key to my motorcycle. The keychain was a gift from my brother.',
            'reviewed_by' => 3, 'date_reviewed' => $daysAgo(1), 'admin_remarks' => 'Answer matches. Bring your school ID at pickup.',
        ]);
        $ins('claim_answer', ['claim_id' => $c2, 'question_id' => $q7, 'submitted_answer' => 'Ride safe', 'is_correct' => 1]);

        $c3 = $ins('claim', [
            'report_id' => $r8, 'claimant_id' => 1, 'date_filed' => $daysAgo(22), 'claim_status' => 'released',
            'ownership_statement' => 'My wallet. It has my library card inside.', 'reviewed_by' => 3, 'date_reviewed' => $daysAgo(21), 'admin_remarks' => 'Verified.',
        ]);
        $ins('retrieval_log', [
            'claim_id' => $c3, 'released_by' => 3, 'claimant_full_name' => 'Ryan Laxamana', 'claimant_age' => 20,
            'claimant_school_id' => '25-9001', 'digital_signature' => '', 'date_released' => $daysAgo(20),
        ]);

        // Notifications
        $n = fn($uid, $type, $msg, $ago, $extra = []) => $ins('notification', $extra + [
            'user_id' => $uid, 'report_id' => null, 'claim_id' => null, 'notif_type' => $type, 'channel' => 'in_app',
            'message' => $msg, 'is_read' => 0, 'date_sent' => $daysAgo($ago),
        ]);
        $n(1, 'match', 'A found item may match your lost "Green tumbler". Open Browse found items to take a look.', 2, ['report_id' => $r5]);
        $n(1, 'claim', 'Your claim for "USB flash drive" was received and is in review.', 1, ['claim_id' => $c1]);
        $n(2, 'claim', 'Your claim for "Motorcycle key with red keychain" was approved. Pick it up from the guard on duty at the New Academic Building. Bring your school ID.', 1, ['claim_id' => $c2, 'channel' => 'email']);
        foreach ([3, 4] as $id) $n($id, 'claim', 'New claim to review: "USB flash drive".', 1, ['claim_id' => $c1]);
        foreach ([3, 4, 5] as $id) $n($id, 'turnover', 'A found "QCU ID with blue lanyard" was reported. Expect a turnover.', 1, ['report_id' => $r3]);

        // The triggers audited the inserts above; today's demo starts with an empty activity log.
        $db->exec('DELETE FROM audit_log');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
