-- Eseguire una sola volta sui database esistenti, dopo un backup.
ALTER TABLE prenotazioni
    ADD COLUMN prezzo_listino DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER numero_ospiti,
    ADD COLUMN sconto_percentuale DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER prezzo_listino;

UPDATE prenotazioni
SET prezzo_listino = COALESCE(prezzo_totale, 0.00),
    sconto_percentuale = 0.00;
