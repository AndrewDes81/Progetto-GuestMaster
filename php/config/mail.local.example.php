<?php

// Copia questo file in mail.local.php e inserisci le credenziali della casella Aruba.
// Per caselle associate a un dominio Aruba: smtps.aruba.it, porta 465, SSL.
// Per caselle gratuite @aruba.it: usa smtp.aruba.it con la stessa porta e cifratura.
return [
    'base_url' => 'https://example.com',
    'host' => 'smtps.aruba.it',
    'port' => 465,
    'username' => 'mailbox@example.com',
    'password' => 'replace-with-mailbox-password',
    'encryption' => 'ssl',
    'from_address' => 'mailbox@example.com',
    'from_name' => 'GuestMaster',
];
