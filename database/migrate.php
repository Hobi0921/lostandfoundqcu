<?php
// Brings an existing database up to date without deleting anything (db:reset would delete every account). Safe to run twice.
require_once __DIR__ . '/../api/lib/db.php';

$pdo = db(config()['db']['name']);
$pdo->exec('ALTER TABLE `user` ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0');
echo "Database is up to date.\n";
