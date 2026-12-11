-- Eseguire una sola volta su un database GuestMaster esistente, dopo un backup.
-- Il primo amministratore registrato acquisira' le strutture e i clienti esistenti.

CREATE TABLE utenti (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    amministratore_id   INT UNSIGNED NULL,
    nome                VARCHAR(150) NOT NULL,
    email               VARCHAR(190) NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    ruolo               ENUM('amministratore', 'dipendente') NOT NULL,
    attivo              TINYINT(1) NOT NULL DEFAULT 1,
    data_creazione      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_utenti_email (email),
    KEY idx_utenti_amministratore (amministratore_id),
    CONSTRAINT fk_utenti_amministratore
        FOREIGN KEY (amministratore_id) REFERENCES utenti (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE strutture
    ADD COLUMN amministratore_id INT UNSIGNED NULL AFTER id,
    ADD KEY idx_strutture_amministratore (amministratore_id),
    ADD CONSTRAINT fk_strutture_amministratore
        FOREIGN KEY (amministratore_id) REFERENCES utenti (id) ON DELETE RESTRICT;

ALTER TABLE clienti
    ADD COLUMN amministratore_id INT UNSIGNED NULL AFTER id,
    DROP INDEX codice_fiscale,
    ADD UNIQUE KEY uq_clienti_amministratore_codice_fiscale (amministratore_id, codice_fiscale),
    ADD KEY idx_clienti_amministratore (amministratore_id),
    ADD CONSTRAINT fk_clienti_amministratore
        FOREIGN KEY (amministratore_id) REFERENCES utenti (id) ON DELETE RESTRICT;
