<?php
/**
 * 0003: tabela app_meta (ustawienia techniczne aplikacji) i identyfikator instalacji.
 * installation_id jest losowy, generowany raz i niezmienny - na nim opiera się klucz licencji.
 * Idempotentna: istniejącego identyfikatora nie nadpisuje.
 */
return [
    'description' => 'Tabela app_meta i installation_id',
    'up' => static function (mysqli $conn): void {
        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `app_meta` (
            `name` varchar(50) NOT NULL,
            `value` mediumtext DEFAULT NULL,
            PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $id = bin2hex(random_bytes(16));
        $stmt = $conn->prepare("INSERT IGNORE INTO `app_meta` (`name`, `value`) VALUES ('installation_id', ?)");
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $stmt->close();
    },
];
