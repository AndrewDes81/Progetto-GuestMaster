-- Eseguire una sola volta sui database esistenti, dopo un backup.
ALTER TABLE prenotazioni
    ADD COLUMN saldo_versato DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER caparra;

-- Mantiene come pagate le prenotazioni gia' segnate a saldo pagato o concluse.
UPDATE prenotazioni
SET saldo_versato = GREATEST(COALESCE(prezzo_totale, 0) - COALESCE(caparra, 0), 0)
WHERE UPPER(stato) IN ('SALDO_PAGATO', 'SALDO_VERSATO', 'CONCLUSA', 'COMPLETATA');

UPDATE prenotazioni
SET saldo = GREATEST(
    COALESCE(prezzo_totale, 0) - COALESCE(caparra, 0) - COALESCE(saldo_versato, 0),
    0
);
