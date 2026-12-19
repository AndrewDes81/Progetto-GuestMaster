-- Eseguire una sola volta su un database MySQL vuoto.
-- Non elimina tabelle o dati esistenti.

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

CREATE TABLE password_reset_tokens (
    user_id         INT UNSIGNED NOT NULL,
    token_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      TIMESTAMP NOT NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_password_reset_token_hash (token_hash),
    KEY idx_password_reset_expires_at (expires_at),
    CONSTRAINT fk_password_reset_user
        FOREIGN KEY (user_id) REFERENCES utenti (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_verification_tokens (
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

CREATE TABLE strutture (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    amministratore_id INT UNSIGNED NULL,
    nome            VARCHAR(150) NOT NULL,
    indirizzo       VARCHAR(255),
    citta           VARCHAR(100),
    provincia       VARCHAR(2),
    cap             VARCHAR(10),
    codice_cin      VARCHAR(50),
    codice_cir      VARCHAR(50),
    modalita_ocr    VARCHAR(20) DEFAULT 'mock',
    api_key_ocr     TEXT,
    data_creazione  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_strutture_amministratore (amministratore_id),
    CONSTRAINT fk_strutture_amministratore
        FOREIGN KEY (amministratore_id) REFERENCES utenti (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stanze (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    struttura_id       INT UNSIGNED,
    nome_stanza        VARCHAR(100) NOT NULL,
    tipologia          VARCHAR(50),
    posti_letto        INT DEFAULT 2,
    prezzo_notte_base  DECIMAL(10,2) DEFAULT 0.00,
    note               TEXT,
    data_creazione     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_stanze_strutture
        FOREIGN KEY (struttura_id) REFERENCES strutture (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clienti (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    amministratore_id    INT UNSIGNED NULL,
    nome                 VARCHAR(100) NOT NULL,
    cognome              VARCHAR(100) NOT NULL,
    codice_fiscale       VARCHAR(16),
    sesso                VARCHAR(1),
    data_nascita         DATE,
    luogo_nascita        VARCHAR(100),
    provincia_nascita    VARCHAR(2),
    stato_nascita        VARCHAR(100) DEFAULT 'ITALIA',
    tipo_documento       VARCHAR(50),
    numero_documento     VARCHAR(50),
    rilasciato_da        VARCHAR(100),
    data_emissione       DATE,
    data_scadenza        DATE,
    email                VARCHAR(150),
    cellulare            VARCHAR(50),
    indirizzo            VARCHAR(255),
    citta                VARCHAR(100),
    provincia_residenza  VARCHAR(2),
    stato_residenza      VARCHAR(100) DEFAULT 'ITALIA',
    note                 TEXT,
    data_creazione       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_clienti_amministratore_codice_fiscale (amministratore_id, codice_fiscale),
    KEY idx_clienti_amministratore (amministratore_id),
    CONSTRAINT fk_clienti_amministratore
        FOREIGN KEY (amministratore_id) REFERENCES utenti (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prenotazioni (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id      INT UNSIGNED,
    stanza_id       INT UNSIGNED,
    data_arrivo     DATE NOT NULL,
    data_partenza   DATE NOT NULL,
    numero_ospiti   INT DEFAULT 1,
    prezzo_listino  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sconto_percentuale DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    prezzo_totale   DECIMAL(10,2) DEFAULT 0.00,
    caparra         DECIMAL(10,2) DEFAULT 0.00,
    saldo_versato   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    saldo           DECIMAL(10,2) DEFAULT 0.00,
    stato           VARCHAR(50) DEFAULT 'PRENOTATA',
    bozza_scadenza_at DATETIME NULL,
    note            TEXT,
    data_creazione  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_prenotazioni_clienti
        FOREIGN KEY (cliente_id) REFERENCES clienti (id) ON DELETE RESTRICT,
    CONSTRAINT fk_prenotazioni_stanze
        FOREIGN KEY (stanza_id) REFERENCES stanze (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
