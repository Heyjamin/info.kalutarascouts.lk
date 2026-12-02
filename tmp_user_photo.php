<?php
mysqli_report(MYSQLI_REPORT_OFF);
require __DIR__ . '/config.php';

function cols(mysqli $db, string $table): void
{
    echo "== $table ==\n";
    $res = @$db->query("SHOW COLUMNS FROM `$table`");
    if (!$res) {
        echo "no table: " . $db->error . "\n";
        return;
    }
    $photo = [];
    while ($row = $res->fetch_assoc()) {
        $name = (string) $row['Field'];
        echo $name . "\n";
        if (preg_match('/photo|avatar|image|picture|logo|scarf/i', $name)) {
            $photo[] = $name;
        }
    }
    $res->free();
    foreach ($photo as $col) {
        $q = @$db->query("SELECT `$col` AS p FROM `$table` WHERE `$col` IS NOT NULL AND `$col` <> '' LIMIT 8");
        echo "-- samples $col --\n";
        if (!$q) {
            echo $db->error . "\n";
            continue;
        }
        while ($row = $q->fetch_assoc()) {
            echo (string) $row['p'] . "\n";
        }
        $q->free();
    }
}

cols($conn_wdb, 'users');
cols($conn_wdb, 'people');
cols($conn_wdb, 'leaders');
