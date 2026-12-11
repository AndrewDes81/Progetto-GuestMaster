<?php
// php/clienti/salva_cliente.php

header('Content-Type: application/json');

// Connessione MySQL via PDO.
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);
guestmaster_require_csrf();

try {
    // Lettura di tutti i dati inviati dal form (incluso l'ID nascosto se siamo in modifica)
    $testoMaiuscolo = static function ($value) {
        $value = trim((string)$value);
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($value, 'UTF-8');
        }

        return strtr(strtoupper($value), [
            'à' => 'À', 'á' => 'Á', 'â' => 'Â', 'ä' => 'Ä',
            'è' => 'È', 'é' => 'É', 'ê' => 'Ê', 'ë' => 'Ë',
            'ì' => 'Ì', 'í' => 'Í', 'î' => 'Î', 'ï' => 'Ï',
            'ò' => 'Ò', 'ó' => 'Ó', 'ô' => 'Ô', 'ö' => 'Ö',
            'ù' => 'Ù', 'ú' => 'Ú', 'û' => 'Û', 'ü' => 'Ü',
            'ç' => 'Ç', 'ñ' => 'Ñ', 'ß' => 'SS'
        ]);
    };

    $id                 = !empty($_POST['id']) ? intval($_POST['id']) : null;
    $nome               = $testoMaiuscolo($_POST['nome'] ?? '');
    $cognome            = $testoMaiuscolo($_POST['cognome'] ?? '');
    $codiceFiscale      = $testoMaiuscolo($_POST['codice_fiscale'] ?? '');
    $sesso              = $testoMaiuscolo($_POST['sesso'] ?? '');
    $dataNascita        = !empty($_POST['data_nascita']) ? $_POST['data_nascita'] : null;
    $luogoNascita       = $testoMaiuscolo($_POST['luogo_nascita'] ?? '');
    $provinciaNascita   = $testoMaiuscolo($_POST['provincia_nascita'] ?? '');
    
    // Dati Documento
    $tipoDocumento      = $testoMaiuscolo($_POST['tipo_documento'] ?? '');
    $numeroDocumento    = $testoMaiuscolo($_POST['numero_documento'] ?? '');
    $rilasciatoDa       = $testoMaiuscolo($_POST['rilasciato_da'] ?? '');
    $dataScadenza       = !empty($_POST['data_scadenza']) ? $_POST['data_scadenza'] : null;

    // Contatti e Residenza
    $email              = trim($_POST['email'] ?? '');
    $cellulare          = $testoMaiuscolo($_POST['cellulare'] ?? '');
    $indirizzo          = $testoMaiuscolo($_POST['indirizzo'] ?? '');
    $citta              = $testoMaiuscolo($_POST['citta'] ?? '');
    $provinciaResidenza = $testoMaiuscolo($_POST['provincia_residenza'] ?? '');
    $note               = $testoMaiuscolo($_POST['note'] ?? '');

    $campiObbligatori = [
        'Nome' => $nome,
        'Cognome' => $cognome,
        'Codice fiscale' => $codiceFiscale,
        'Sesso' => $sesso,
        'Data di nascita' => $dataNascita,
        'Luogo di nascita' => $luogoNascita,
        'Provincia di nascita' => $provinciaNascita,
        'Tipo documento' => $tipoDocumento,
        'Numero documento' => $numeroDocumento,
        'Rilasciato da' => $rilasciatoDa,
        'Data di scadenza del documento' => $dataScadenza,
        'Email' => $email,
        'Cellulare' => $cellulare,
        'Indirizzo' => $indirizzo,
        'Comune di residenza' => $citta,
        'Provincia di residenza' => $provinciaResidenza,
    ];
    foreach ($campiObbligatori as $campo => $valore) {
        if (trim((string)$valore) === '') {
            throw new Exception($campo . ' è obbligatorio.');
        }
    }

    if (!in_array($sesso, ['M', 'F'], true)) {
        throw new Exception('Seleziona un valore valido per il sesso.');
    }

    if (strlen($provinciaNascita) !== 2 || strlen($provinciaResidenza) !== 2) {
        throw new Exception('Le province devono essere indicate con la sigla di due lettere.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Email non valida.');
    }

    // Se è stato passato un ID, siamo in fase di MODIFICA esplicita
    if ($id) {
        guestmaster_require_owned_client($id, $utente);
        // Verifichiamo che il codice fiscale non appartenga già a un UN ALTRO utente (per evitare conflitti unici)
        if (!empty($codiceFiscale)) {
            $stmtConflict = $pdo->prepare(
                'SELECT id FROM clienti
                 WHERE amministratore_id = :amministratore_id
                   AND UPPER(codice_fiscale) = :cf AND id != :id LIMIT 1'
            );
            $stmtConflict->execute([
                'cf' => $codiceFiscale,
                'id' => $id,
                'amministratore_id' => $amministratoreId,
            ]);
            if ($stmtConflict->fetch()) {
                throw new Exception('Il codice fiscale inserito è già associato a un altro cliente.');
            }
        }

        $sqlUpdate = "UPDATE clienti SET 
            nome = :nome, 
            cognome = :cognome, 
            codice_fiscale = :codice_fiscale,
            sesso = :sesso, 
            data_nascita = :data_nascita, 
            luogo_nascita = :luogo_nascita, 
            provincia_nascita = :provincia_nascita, 
            tipo_documento = :tipo_documento, 
            numero_documento = :numero_documento, 
            rilasciato_da = :rilasciato_da, 
            data_scadenza = :data_scadenza, 
            email = :email, 
            cellulare = :cellulare, 
            indirizzo = :indirizzo, 
            citta = :citta,
            provincia_residenza = :provincia_residenza,
            note = :note 
          WHERE id = :id AND amministratore_id = :amministratore_id";

        $stmtUpdate = $pdo->prepare($sqlUpdate);
        $stmtUpdate->execute([
            'nome'              => $nome,
            'cognome'           => $cognome,
            'codice_fiscale'    => !empty($codiceFiscale) ? $codiceFiscale : null,
            'sesso'             => $sesso,
            'data_nascita'      => $dataNascita,
            'luogo_nascita'     => $luogoNascita,
            'provincia_nascita' => $provinciaNascita,
            'tipo_documento'    => $tipoDocumento,
            'numero_documento'  => $numeroDocumento,
            'rilasciato_da'     => $rilasciatoDa,
            'data_scadenza'     => $dataScadenza,
            'email'             => $email,
            'cellulare'         => $cellulare,
            'indirizzo'         => $indirizzo,
            'citta'             => $citta,
            'provincia_residenza' => $provinciaResidenza,
            'note'              => $note,
            'id'                => $id,
            'amministratore_id' => $amministratoreId,
        ]);

        // Recuperiamo il record aggiornato
        $stmtGet = $pdo->prepare('SELECT * FROM clienti WHERE id = :id AND amministratore_id = :amministratore_id');
        $stmtGet->execute(['id' => $id, 'amministratore_id' => $amministratoreId]);
        $clienteAggiornato = $stmtGet->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'cliente_esistente' => true,
            'message' => 'Cliente modificato con successo!',
            'cliente' => $clienteAggiornato
        ]);
        exit;
    }

    // Evita duplicati di codice fiscale all'interno dello stesso account.
    $clienteEsistente = null;
    if (!empty($codiceFiscale)) {
        $stmtCheck = $pdo->prepare(
            'SELECT * FROM clienti
             WHERE amministratore_id = :amministratore_id AND UPPER(codice_fiscale) = :cf LIMIT 1'
        );
        $stmtCheck->execute(['cf' => $codiceFiscale, 'amministratore_id' => $amministratoreId]);
        $clienteEsistente = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    }

    if ($clienteEsistente) {
        echo json_encode([
            'success' => true,
            'cliente_esistente' => true,
            'message' => 'Cliente già registrato.',
            'cliente' => $clienteEsistente
        ]);
        exit;
    }

    // 2. Inserimento del nuovo cliente se non esiste
    $sqlInsert = "INSERT INTO clienti (
                    amministratore_id, nome, cognome, codice_fiscale, sesso, data_nascita, luogo_nascita,
                    provincia_nascita, tipo_documento, numero_documento, rilasciato_da, 
                    data_scadenza, email, cellulare, indirizzo, citta, provincia_residenza, note, data_creazione
                  ) VALUES (
                    :amministratore_id, :nome, :cognome, :codice_fiscale, :sesso, :data_nascita, :luogo_nascita,
                    :provincia_nascita, :tipo_documento, :numero_documento, :rilasciato_da, 
                    :data_scadenza, :email, :cellulare, :indirizzo, :citta, :provincia_residenza, :note, NOW()
                  )";

    $stmtInsert = $pdo->prepare($sqlInsert);
    $stmtInsert->execute([
        'amministratore_id' => $amministratoreId,
        'nome'              => $nome,
        'cognome'           => $cognome,
        'codice_fiscale'    => !empty($codiceFiscale) ? $codiceFiscale : null,
        'sesso'             => $sesso,
        'data_nascita'      => $dataNascita,
        'luogo_nascita'     => $luogoNascita,
        'provincia_nascita' => $provinciaNascita,
        'tipo_documento'    => $tipoDocumento,
        'numero_documento'  => $numeroDocumento,
        'rilasciato_da'     => $rilasciatoDa,
        'data_scadenza'     => $dataScadenza,
        'email'             => $email,
        'cellulare'         => $cellulare,
        'indirizzo'         => $indirizzo,
        'citta'             => $citta,
        'provincia_residenza' => $provinciaResidenza,
        'note'              => $note
    ]);

    $nuovoId = $pdo->lastInsertId();
    $stmtGet = $pdo->prepare('SELECT * FROM clienti WHERE id = :id AND amministratore_id = :amministratore_id');
    $stmtGet->execute(['id' => $nuovoId, 'amministratore_id' => $amministratoreId]);
    $nuoviDati = $stmtGet->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'cliente_esistente' => false,
        'message' => 'Nuovo cliente registrato con successo!',
        'cliente' => $nuoviDati
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>