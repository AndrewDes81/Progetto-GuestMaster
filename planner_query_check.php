<?php
require __DIR__ . '/php/config/db.php';

$tenantId = (int)$pdo->query('SELECT id FROM utenti ORDER BY id LIMIT 1')->fetchColumn();
$prenotazioni = $pdo->prepare(
    "SELECT p.id, p.cliente_id, p.stanza_id, s.struttura_id,
            p.data_arrivo AS dal, p.data_partenza AS al,
            p.numero_ospiti, s.nome_stanza, st.nome AS struttura_nome,
            c.nome AS cliente_nome, c.cognome AS cliente_cognome,
            p.stato, p.bozza_scadenza_at, p.note
     FROM prenotazioni p
     JOIN stanze s ON s.id = p.stanza_id
     JOIN strutture st ON st.id = s.struttura_id
     LEFT JOIN clienti c ON c.id = p.cliente_id
                          AND c.amministratore_id = :cliente_amministratore_id
     WHERE st.amministratore_id = :amministratore_id
     ORDER BY p.data_arrivo"
);
$prenotazioni->execute([
    ':cliente_amministratore_id' => $tenantId,
    ':amministratore_id' => $tenantId,
]);

$stanze = $pdo->prepare(
    'SELECT s.id, s.struttura_id, s.nome_stanza, st.nome AS struttura_nome
     FROM stanze s
     JOIN strutture st ON st.id = s.struttura_id
     WHERE st.amministratore_id = :planner_amministratore_id
     ORDER BY st.nome, s.nome_stanza'
);
$stanze->execute([':planner_amministratore_id' => $tenantId]);

echo "Planner queries passed\n";
