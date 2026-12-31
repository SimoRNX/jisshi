# Baseline di equivalenza Laravel

Livelli: E0 inventario, E1 contratto, E2 comportamento, E3 dati, E4 operativo. La fase baseline è completa solo con inventario meccanico schema/URL/API/backup generato dal runtime corrente in CI, snapshot sintetici, negativi cross-tenant e budget hosting condiviso. La migrazione è completa solo a E4 sul candidato Laravel. Divergenze tra comportamento reale e documentazione sono registrate come decisioni esplicite; nessuna parità è dichiarata senza evidenze.

Aree critiche: installer/piattaforma vuota, autenticazione/MFA/passkey/recupero/sessioni, contesto superadmin, impersonificazione, tenant, anagrafiche, registro/pagelle, Gestioni, import/export, riferimenti ministeriali, API/webhook, PWA, backup/ripristino selettivo, aggiornamento/rollback e manutenzione senza cron.
