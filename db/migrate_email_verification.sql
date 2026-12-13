-- Eseguire una volta sui database esistenti per abilitare la registrazione
-- autonoma con verifica dell'indirizzo email.
CREATE TABLE IF NOT EXISTS email_verification_tokens (
    user_id         INT UNSIGNED NOT NULL,
    token_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      TIMESTAMP NOT NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_email_verification_token_hash (token_hash),
    KEY idx_email_verification_expires_at (expires_at),
    CONSTRAINT fk_email_verification_user
        FOREIGN KEY (user_id) REFERENCES utenti (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
