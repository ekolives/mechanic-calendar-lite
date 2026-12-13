<?php
/**
 * 0007: documents.decision (pending / accepted / rejected) - decyzja klienta dla wycen. Idempotentna.
 */
return [
    'description' => 'Dokumenty: decyzja klienta (oczekuje / zaakceptowana / odrzucona)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'decision', "varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending / accepted / rejected (wyceny)'");
    },
];
