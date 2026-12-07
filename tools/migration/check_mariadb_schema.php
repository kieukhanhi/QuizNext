<?php

declare(strict_types=1);

// Deliberately CI-only; never accepts arbitrary production DB credentials.
if (getenv('QUIZNEXT_MARIADB_SCHEMA_CI') !== '1'
    || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'mariadb'
    || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_PORT') !== '3307'
    || getenv('DB_DATABASE') !== 'quiznext_mariadb_ci'
    || getenv('DB_USERNAME') !== 'quiznext_ci') {
    fwrite(STDERR, "Refusing non-isolated MariaDB schema inspection.\n");
    exit(2);
}

$pdo = new PDO(
    'mysql:host=127.0.0.1;port=3307;dbname=quiznext_mariadb_ci;charset=utf8mb4',
    'quiznext_ci',
    (string) getenv('DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$tables = ['migrations', 'users', 'question_categories', 'questions', 'exam_attempts', 'scoring_rules', 'report_exports'];
$query = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
foreach ($tables as $table) {
    $query->execute([$table]);
    if ((int) $query->fetchColumn() !== 1) {
        fwrite(STDERR, "Missing isolated schema table: {$table}\n");
        exit(1);
    }
}

$checks = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = ? AND CONSTRAINT_NAME = ?');
foreach (['question_categories_ck_1', 'users_ck_1', 'report_exports_state_ck'] as $name) {
    $checks->execute(['CHECK', $name]);
    if ((int) $checks->fetchColumn() !== 1) {
        fwrite(STDERR, "Missing MariaDB CHECK constraint: {$name}\n");
        exit(1);
    }
}

echo "MariaDB isolated migrations + required CHECK constraints verified.\n";
