<?php
// php/strutture/salva_struttura.php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();
guestmaster_require_admin($utente);
$amministratoreId = guestmaster_tenant_id($utente);

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }
    guestmaster_require_csrf($input['csrf_token'] ?? null);

    if (!$input || empty($input['nome'])) {
        throw new Exception("Il nome della struttura è obbligatorio.");
    }

    $nome = trim($input['nome']);
    $citta = trim($input['citta'] ?? '');
    $cin = trim($input['codice_cin'] ?? '');
    $id = $input['id'] ?? null;
    if (!empty($id)) {
        guestmaster_require_owned_structure($id, $utente);
    }

    // Iniziamo la transazione esplicita
    $pdo->beginTransaction();

    // 1. CONTROLLO UNICITÀ CIN (Se non è vuoto)
    if (!empty($cin)) {
        $sqlCin = "SELECT id FROM strutture WHERE amministratore_id = :amministratore_id AND codice_cin = :cin";
        $paramsCin = [':cin' => $cin, ':amministratore_id' => $amministratoreId];

        if (!empty($id)) {
            $sqlCin .= " AND id != :id";
            $paramsCin[':id'] = $id;
        }

        $stmtCin = $pdo->prepare($sqlCin);
        $stmtCin->execute($paramsCin);

        if ($stmtCin->fetch()) {
            throw new Exception("Esiste già un'altra struttura registrata con il Codice CIN: " . $cin);
        }
    }

    // 2. CONTROLLO DUPLICATO NOME + CITTA (Evita omonimie nella stessa località)
    if (!empty($citta)) {
        $sqlDup = "SELECT id FROM strutture WHERE amministratore_id = :amministratore_id AND LOWER(nome) = LOWER(:nome) AND LOWER(citta) = LOWER(:citta)";
        $paramsDup = [':nome' => $nome, ':citta' => $citta, ':amministratore_id' => $amministratoreId];

        if (!empty($id)) {
            $sqlDup .= " AND id != :id";
            $paramsDup[':id'] = $id;
        }

        $stmtDup = $pdo->prepare($sqlDup);
        $stmtDup->execute($paramsDup);

        if ($stmtDup->fetch()) {
            throw new Exception("Esiste già una struttura con questo nome a " . $citta . ".");
        }
    }

    if (!empty($id)) {
        // UPDATE Struttura esistente
        $sql = "UPDATE strutture SET 
                    nome = :nome, 
                    indirizzo = :indirizzo, 
                    citta = :citta, 
                    provincia = :provincia, 
                    cap = :cap, 
                    codice_cin = :codice_cin, 
                    codice_cir = :codice_cir, 
                    modalita_ocr = :modalita_ocr, 
                    api_key_ocr = :api_key_ocr 
                WHERE id = :id AND amministratore_id = :amministratore_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id'           => $id,
            ':nome'         => $nome,
            ':indirizzo'    => $input['indirizzo'] ?? null,
            ':citta'        => $input['citta'] ?? null,
            ':provincia'    => $input['provincia'] ?? null,
            ':cap'          => $input['cap'] ?? null,
            ':codice_cin'   => !empty($cin) ? $cin : null,
            ':codice_cir'   => $input['codice_cir'] ?? null,
            ':modalita_ocr' => $input['modalita_ocr'] ?? 'mock',
            ':api_key_ocr'  => $input['api_key_ocr'] ?? null,
            ':amministratore_id' => $amministratoreId
        ]);
        
        $strutturaId = $id;
        $message = "Struttura aggiornata con successo!";
    } else {
        // INSERT Nuova Struttura
        $sql = "INSERT INTO strutture (
                    amministratore_id, nome, indirizzo, citta, provincia, cap,
                    codice_cin, codice_cir, modalita_ocr, api_key_ocr
                ) VALUES (
                    :amministratore_id, :nome, :indirizzo, :citta, :provincia, :cap,
                    :codice_cin, :codice_cir, :modalita_ocr, :api_key_ocr
                )";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nome'         => $nome,
            ':indirizzo'    => $input['indirizzo'] ?? null,
            ':citta'        => $input['citta'] ?? null,
            ':provincia'    => $input['provincia'] ?? null,
            ':cap'          => $input['cap'] ?? null,
            ':codice_cin'   => !empty($cin) ? $cin : null,
            ':codice_cir'   => $input['codice_cir'] ?? null,
            ':modalita_ocr' => $input['modalita_ocr'] ?? 'mock',
            ':api_key_ocr'  => $input['api_key_ocr'] ?? null,
            ':amministratore_id' => $amministratoreId
        ]);
        
        $strutturaId = $pdo->lastInsertId();
        $message = "Struttura creata con successo!";
    }

    // Conferma della transazione
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => $message,
        'id'      => $strutturaId
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}