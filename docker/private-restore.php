<?php
// CLI-only deployment restore. No HTTP endpoint and no backup content in Git.
if (PHP_SAPI !== 'cli' || !getenv('PRIVATE_RESTORE_SHA256')) { exit(1); }
try {
    $sql = '';
    for ($i = 1; $i <= 5; $i++) {
        $part = getenv('PRIVATE_RESTORE_PART_'.$i);
        if ($part === false || $part === '') { throw new RuntimeException('Missing restore part'); }
        $sql .= ($i === 1 ? '' : "\n").$part;
    }
    if (!hash_equals(getenv('PRIVATE_RESTORE_SHA256'), hash('sha256', $sql))) {
        throw new RuntimeException('Restore checksum mismatch');
    }
    // Strip the psql-specific directive; the remaining SQL includes its own transaction.
    $sql = preg_replace('/^\\\\set ON_ERROR_STOP on\r?\n/m', '', $sql);
    if (getenv('DB_CONNECTION') !== 'pgsql' || !getenv('DB_URL') || !getenv('APP_KEY')) {
        throw new RuntimeException('Incorrect restoration environment');
    }
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
    $pdo->exec($sql);
    $tables = ['users','admins','elections','positions','candidates','elector_entries','participations','ballot_envelopes','audit_events','password_reset_events'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = (int)$pdo->query('SELECT COUNT(*) FROM "'.$table.'"')->fetchColumn();
    }
    echo 'PRIVATE_RESTORE_COMPLETE '.json_encode($counts).PHP_EOL;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    // Do not disclose SQL, credentials, or election records in deployment logs.
    fwrite(STDERR, 'Private restore failed; exception class: '.get_class($e).' code: '.$e->getCode().PHP_EOL);
    exit(1);
}
