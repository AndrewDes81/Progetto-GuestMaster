ALTER TABLE prenotazioni
    ADD COLUMN bozza_scadenza_at DATETIME NULL AFTER stato;
