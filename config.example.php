<?php
// Copy to config.php (gitignored) and set the demo passwords.
return [
    'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'ifind_qcu', 'user' => 'root', 'pass' => ''],
    'test_db_name' => 'ifind_qcu_test',
    'testing' => true,
    'demo_passwords' => [
        'laxamana.25-9001@qcu.edu.ph' => 'set-me',
        'candaza.25-9002@qcu.edu.ph' => 'set-me',
        'k.segarra@qcu.edu.ph' => 'set-me',
        'c.jimenez@qcu.edu.ph' => 'set-me',
        'j.fontanilla@qcu.edu.ph' => 'set-me',
        'r.labuni@qcu.edu.ph' => 'set-me',
    ],
];
