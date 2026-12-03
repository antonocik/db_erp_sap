-- =====================================================================
--  Sistem ERP Terpadu - Migration: password hardening
--  Jalankan sekali pada database yang sudah ada.
-- =====================================================================

ALTER TABLE users
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash,
    ADD COLUMN password_changed_at DATETIME NULL AFTER must_change_password;
