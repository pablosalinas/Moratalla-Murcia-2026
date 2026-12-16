<?php
// migrations/110_add_celebrations_custom_timings.php
// Añade columnas opcionales por acontecimiento para rango de visibilidad (días antes/después),
// tiempo activo en pantalla y duración de efectos visuales.

if (!isset($pdo)) {
    require_once __DIR__ . '/../config.php';
    $pdo = getDB();
}

$columns = [
    'days_before' => "ALTER TABLE `celebrations` ADD COLUMN `days_before` INT NULL DEFAULT NULL AFTER `easter_offset`",
    'days_after' => "ALTER TABLE `celebrations` ADD COLUMN `days_after` INT NULL DEFAULT NULL AFTER `days_before`",
    'display_duration' => "ALTER TABLE `celebrations` ADD COLUMN `display_duration` INT NULL DEFAULT NULL AFTER `days_after`",
    'effect_duration' => "ALTER TABLE `celebrations` ADD COLUMN `effect_duration` INT NULL DEFAULT NULL AFTER `display_duration`",
];

foreach ($columns as $colName => $alterSql) {
    $exists = $pdo->query("SHOW COLUMNS FROM `celebrations` LIKE " . $pdo->quote($colName))->fetch();
    if (!$exists) {
        $pdo->exec($alterSql);
    }
}
