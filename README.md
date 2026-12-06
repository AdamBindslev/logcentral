# 📌 Logcentral – RSS // ANALOG

En analog, rolig og selvhostet **logcentral** (fotoopslagstavle), der samler RSS- og Atom-feeds fra uafhængige [Fotologbog](https://github.com/AdamBindslev/fotologbog)-installationer (og andre personlige fotoblogs) ét fælles sted.

Bygget som et søsterprojekt til **Fotologbog** i samme analoge terrakotta-, manila- og skrivemaskineæstetik — tænkt som et *"asocialt socialt medie"*, hvor hver fotograf ejer sin egen server, og opslagstavlen blot fungerer som en kurateret indgangsportal videre ind til den enkelte fotolog.

Drevet af standard **PHP 8+ og SQLite** — nul build-trin, nul ekstern database og 100% self-hosted skrifttyper.

---

## ⚡ Nøglefunktioner

* **Analog opslagstavle-æstetik:**
  * Samme visuelle DNA som Fotologbog (terrakotta kraftomslag, manila fotokort, Bebas Neue, Fraunces & Courier Prime — 100% self-hosted uden eksterne skrifttypekald).
  * Viser foto, analog dato (`YYYY.MM.DD`), titel, lokation (hvis tilgængelig) og fotograf/fotolog — og linker direkte videre til opslaget på fotografens egen server.
  * Klassisk sideinddeling (24 fotos pr. side) uden uendelig scroll.

* **Fotologbog-klar + generel RSS 2.0 & Atom:**
  * Forstår Fotologbogs analoge titler, lokationsstempel (`⌖`) og `<enclosure>`-billeder.
  * Fungerer også med generelle RSS 2.0 og Atom fotoblogs (`<enclosure>`, `<media:content>`, `<media:thumbnail>` eller første `<img>`).
  * Viser kun opslag med billede.

* **Lokal thumbnail-cache (hurtig & hensynsfuld):**
  * Downloader og skalerer automatisk thumbnails til maks. 800px bredde via PHP GD i `cache/thumbs/`.
  * Giver lynhurtig sideindlæsning og skåner båndbredden hos de små personlige fotolog-servere.
  * Synkroniserer løbende med kilderne: slettes et opslag i fotografens feed, fjernes både opslag og lokal thumbnail automatisk fra Logcentral (fuld kontrol over eget indhold).

* **Vejviser, filtrering, OPML & samlet RSS:**
  * **Vejviser (`/directory.php` / `/vejviser`):** Oversigt over alle tilknyttede fotologs med antal fotos, seneste opdatering og links.
  * **Filtrering:** Klik på en fotograf eller vælg i filtermenuen for kun at se opslag fra én fotolog ad gangen.
  * **OPML (`/opml.php`):** 1-kliks eksport af alle tilknyttede fotologs til din egen RSS-læser.
  * **Samlet RSS (`/rss.php`):** Ét samlet RSS 2.0 feed for hele opslagstavlen.

* **Kurator-admin & offentlige forslag:**
  * **Skjult admin-panel (`/admin/`):** PIN-beskyttet med rate limiting, CSRF-beskyttelse, **Lockdown Mode** og 1-kliks SQLite-backup.
  * **Foreslå din fotolog (`/submit.php` / `/foreslaa`):** Besøgende kan indsende deres RSS-feed, som lander i en godkendelseskø i admin-panelet (beskyttet af honeypot og rate limit).

---

## 🚀 Installation & Kom i gang

### 1. Kopiér filerne til dit webhotel
Upload hele kildekoden til roden (eller en undermappe) af dit webhotel via SFTP eller Git.

### 2. Sæt skriverettigheder
PHP skal kunne skrive SQLite-databasen og gemme thumbnails:
```bash
chmod 775 data cache cache/thumbs
```

### 3. Lokal konfiguration (valgfrit)
Kopiér `config.local.example.php` til `config.local.php` og tilpas titel, undertitel og evt. `SITE_URL`:
```php
<?php
define('SITE_TITLE', 'MIN LOGCENTRAL // RSS');
define('SITE_SUBTITLE', 'Et asocialt socialt medie — uafhængige fotologs samlet ét sted.');
define('SITE_URL', 'https://logcentral.ditdomaene.dk');
```
`config.local.php` ignoreres automatisk af Git, så dine egne indstillinger ikke overskrives ved opdateringer.

### 4. Log ind og tilføj de første fotologs
1. Besøg `https://ditdomaene.dk/admin/`.
2. Log ind med standard PIN-koden: **`1234`**.
3. Gå straks til fanen **Indstillinger** og skift til din egen PIN-kode.
4. Tilføj de første RSS-feeds under fanen **Fotologs**.

### 5. Automatisk opdatering (valgfrit cronjob)
Opslagstavlen opdaterer automatisk forældede feeds ved sidevisning (hvert 30. minut som standard), så den virker ud af boksen på ethvert webhotel.
Vil du hellere opdatere i baggrunden via cronjob, kan du køre:
```bash
*/30 * * * * php /sti/til/logcentral/cron.php
```
Eller kalde den hemmelige HTTP cron-URL, som du finder under **Admin → Indstillinger**.

---

## 🛠️ Serverkrav

* PHP 8.0 eller nyere
* PHP-udvidelser: `pdo_sqlite`, `simplexml`, `libxml`, `curl` (eller `allow_url_fopen`)
* Anbefalet: `gd` (til lokal thumbnail-cache; falder ellers pænt tilbage til eksterne billeder)
* Apache med `mod_rewrite` (eller tilsvarende Nginx-regler, der blokerer `/data/`, `/includes/` og script-afvikling i `/cache/`)

Log ind i `/admin/` og besøg `/check.php` for at verificere alle serverkrav.

---

## 📄 Licens

Udgivet under [MIT Licensen](LICENSE). Du er velkommen til at sætte din egen Logcentral op, tilpasse designet og dele med andre fotografer.
