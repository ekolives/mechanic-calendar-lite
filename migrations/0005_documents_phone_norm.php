<?php
/**
 * 0005: documents.phone_norm (telefon znormalizowany: same cyfry, bez prefiksu 48) z indeksem
 * i uzupełnienie istniejących dokumentów. Idempotentna.
 */
return [
    'description' => 'Dokumenty: phone_norm z indeksem',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'phone_norm', "varchar(50) NOT NULL DEFAULT '' AFTER `phone`");

        $idx = $conn->query("SHOW INDEX FROM `documents` WHERE Key_name = 'phone_norm'");
        $hasIndex = $idx && $idx->num_rows > 0;
        if (!$hasIndex) {
            mig_exec($conn, 'ALTER TABLE `documents` ADD INDEX `phone_norm` (`phone_norm`)');
        }

        require_once __DIR__ . '/../sys-backend/documents_lib.php';
        $res = $conn->query("SELECT document_id, phone FROM documents WHERE phone <> '' AND phone_norm = ''");
        $upd = $conn->prepare('UPDATE documents SET phone_norm = ? WHERE document_id = ?');
        while ($res && ($r = $res->fetch_assoc())) {
            $norm = doc_normalize_phone((string)$r['phone']);
            $id = (int)$r['document_id'];
            $upd->bind_param('si', $norm, $id);
            $upd->execute();
        }
        $upd->close();
    },
];
