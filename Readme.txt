GuestMaster - configurazione MySQL
==================================

Database
--------
Il sito usa MySQL tramite PDO. Il file db/init.sql crea le tabelle su un
database vuoto e non elimina tabelle o dati esistenti.

Hosting condiviso:
1. Crea un database MySQL dal pannello del provider.
2. Se il database è nuovo, importa db/init.sql. Se GuestMaster è già
   installato, fai prima un backup e importa una sola volta
   db/migrate_auth.sql: non importare db/init.sql su un database esistente.
   Il primo amministratore registrato acquisirà le strutture e i clienti
   attualmente senza proprietario.
3. Copia php/config/db.local.example.php in php/config/db.local.php e
   inserisci i dati mostrati dal pannello Aruba (host, nome DB, utente e
   password). DB_PORT e' normalmente 3306.
4. Verifica che PHP abbia abilitata l'estensione pdo_mysql.
   La cartella php/config e' protetta dall'accesso HTTP tramite .htaccess;
   il file db.local.php e' escluso da Git.
5. Per un database già esistente, dopo aver fatto un backup, importa una sola
   volta db/migrate_saldo_versato.sql (dopo db/migrate_auth.sql, se necessario).
6. Apri /login.php: il form di registrazione del primo amministratore viene
   mostrato solo quando non esistono utenti. Dopo il primo accesso, da
   "Nuovo amministratore" un amministratore può creare un altro account
   amministratore indipendente: il nuovo account parte senza strutture e vede
   solo i dati che inserisce nel proprio tenant. Gli account dipendenti si
   creano invece da "Utenze dipendenti" e condividono le strutture del loro
   amministratore.

Non caricare o condividere il file db.local.php e non inserire credenziali
reali nel file di esempio.

Docker in locale
----------------
1. Copia .env.example in un file fuori dalla cartella del progetto e imposta
   password robuste.
2. Avvia con: docker compose --env-file ..\guestmaster.env up --build -d
   (adatta il percorso al file creato).
3. Apri http://localhost:8088

MySQL esegue db/init.sql solo quando inizializza un volume dati vuoto. Se il
volume contiene gia' dati, lo script non viene rieseguito: per aggiornare un
database preesistente importa, dopo un backup, db/migrate_auth.sql se non e'
gia' stato eseguito e db/migrate_saldo_versato.sql una sola volta.

------------------------------------------------------
******** amministratore: *********
andreadesantis.da@gmail.com  -- Elettronica1

*********** Utentenza dipendenti
andrew.des1981@gmail.com  --- Cambiala01!@
-----------------------------------------------------

2 amministratore
immagrassi0@gmail.com
immagrassi1983

-------------------------------------
12/12/2026 
creata nuova casella mail Aruba
info@desantisandrea.it
Elettronica1!@

