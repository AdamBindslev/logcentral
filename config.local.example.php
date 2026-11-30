<?php
/**
 * Eksempel på lokal konfiguration for Logcentral.
 * Kopiér denne fil til `config.local.php` og tilpas værdierne.
 * `config.local.php` ignoreres automatisk af Git.
 */

define('SITE_TITLE', 'MIN LOGCENTRAL // RSS');
define('SITE_SUBTITLE', 'Et asocialt socialt medie — uafhængige fotologs samlet ét sted.');
define('SITE_DESCRIPTION', 'Fælles analog fotoopslagstavle der samler personlige fotologs via RSS.');
define('SITE_CURATOR', 'Dit Navn');

// Valgfri fast URL (anbefales i produktion, uden afsluttende skråstreg)
// define('SITE_URL', 'https://logcentral.ditdomaene.dk');

// Valgfri Counter.dev statistik (lad stå tom for ingen tracking)
define('COUNTER_DEV_ID', '');

// Antal fotokort pr. side (standard: 24)
// define('POSTS_PER_PAGE', 24);

// Hvor ofte feeds opdateres i minutter (standard: 30)
// define('FEED_REFRESH_MINUTES', 30);
