<?php

// Copia questo file in mail.local.php e inserisci le credenziali della casella Aruba.
// Per caselle associate a un dominio Aruba: smtps.aruba.it, porta 465, SSL.
// Per caselle gratuite @aruba.it: usa smtp.aruba.it con la stessa porta e cifratura.
return [
    'base_url' => 'https://desantisandrea.it',
    'host' => 'smtps.aruba.it',
    'port' => 465,
    'username' => 'info@desantisandrea.it',
    'password' => 'Elettronica1!',
    'encryption' => 'ssl',
    'from_address' => 'info@desantisandrea.it',
    'from_name' => 'GuestMaster',
];
