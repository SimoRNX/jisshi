# Matrice normativa e requisiti verificabili

Ultima revisione documentale: 2026-12-31.

Questa matrice collega funzioni, fonti, responsabilità, workflow, evidenze e test. Descrive requisiti e controlli verificabili; **non costituisce parere legale né dichiarazione di conformità GDPR, certificazione ISO/IEC 27001, qualificazione ACN, accreditamento ministeriale o conformità WCAG**. Applicabilità e adempimenti dipendono da tipologia e ordine di scuola, modello di erogazione, contratti, manuali interni e disposizioni vigenti alla data di uso.

## Come leggere la matrice

- Gli identificativi `NM-*` sono stabili e non vengono riusati; requisiti superati restano citati come deprecati.
- Stati ammessi: `disponibile` con test, `anteprima`, `predisposto non attivo`, `pianificato`, `esterno`.
- `Predisposto non attivo` significa adapter, configurazione, validazione e fallback presenti, ma attivazione subordinata ad accreditamenti, contratti, credenziali o verifiche esterne.
- Ogni issue funzionale e pull request deve citare gli ID `NM-*`, le fonti verificate e i test eseguiti.
- Le fonti annuali o evolutive vanno riverificate prima di usarle come criterio di accettazione.

## Registro fonti

| ID | Fonte | Emittente | Data/versione | URL ufficiale | Verificata il | Ambito | Revisione |
| --- | --- | --- | --- | --- | --- | --- | --- |
| SRC-GDPR | Regolamento (UE) 2016/679 | Unione europea | 2016-04-27 | https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX%3A32016R0679 | 2026-12-31 | Privacy, diritti, sicurezza, responsabili | annuale o a evento |
| SRC-PRIVACY-IT | D.Lgs. 196/2003 e s.m.i. | Repubblica italiana | testo vigente | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2003-06-30;196 | 2026-12-31 | Codice privacy | annuale o a evento |
| SRC-CAD | D.Lgs. 82/2005, Codice amministrazione digitale | Repubblica italiana | testo vigente | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-03-07;82 | 2026-12-31 | Identità, documenti, pagamenti, interoperabilità | annuale o a evento |
| SRC-AGID-DOC | Linee Guida AgID formazione/gestione/conservazione documenti informatici | AgID | 2020-09-10, mod. 2021 | https://www.agid.gov.it/it/agenzia/stampa-e-comunicazione/notizie/2020/09/11/documento-informatico-pubblicate-linee-guida | 2026-12-31 | Protocollo e conservazione | annuale o a evento |
| SRC-AGID-ACCESS | Legge 4/2004, D.Lgs. 106/2018 e Linee Guida AgID accessibilità | Repubblica italiana / AgID | testi vigenti | https://www.agid.gov.it/it/design-servizi/accessibilita | 2026-12-31 | Accessibilità servizi digitali | annuale o a evento |
| SRC-WCAG | WCAG 2.2 | W3C | 2023-10-05 | https://www.w3.org/TR/WCAG22/ | 2026-12-31 | Obiettivo tecnico accessibilità | annuale o a evento |
| SRC-OWASP | OWASP Application Security Verification Standard | OWASP | versione da fissare a ogni revisione | https://owasp.org/www-project-application-security-verification-standard/ | 2026-12-31 | Verifica sicurezza applicativa | annuale o a evento |
| SRC-ISO27001 | ISO/IEC 27001:2022 | ISO/IEC | 2022 | https://www.iso.org/standard/27001 | 2026-12-31 | Sistema di gestione sicurezza informazioni | annuale o a evento |
| SRC-ACN | Regolamento ACN servizi cloud per la PA | ACN | regime ordinario dal 2024-08-01 | https://www.acn.gov.it/portale/cloud | 2026-12-31 | Qualificazione cloud, se applicabile | annuale o a evento |
| SRC-MIM-DATI | Portale unico dei dati della scuola | Ministero dell’istruzione e del merito | catalogo corrente | https://dati.istruzione.it/opendata/ | 2026-12-31 | Codici meccanografici e riferimenti | annuale o a evento |
| SRC-SIDI | Anagrafe nazionale studenti e flussi SIDI | Ministero dell’istruzione e del merito | note operative annuali | https://www.istruzione.it/ | 2026-12-31 | Anagrafe e flussi ministeriali | annuale o a evento |
| SRC-SPID | Regole tecniche SPID | AgID | testo vigente | https://www.agid.gov.it/it/piattaforme/spid | 2026-12-31 | Identità digitale | annuale o a evento |
| SRC-CIE | Carta d’identità elettronica e servizi online | Ministero dell’interno / AgID | testo vigente | https://www.cartaidentita.interno.gov.it/ | 2026-12-31 | Identità digitale | annuale o a evento |
| SRC-EIDAS | Regolamento (UE) 910/2014 e s.m.i. | Unione europea | testo vigente | https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX%3A32014R0910 | 2026-12-31 | Identificazione e firme elettroniche | annuale o a evento |
| SRC-PAGOPA | Linee guida e specifiche pagoPA / Pago in Rete | AgID / PagoPA / MIM | versioni vigenti | https://www.pagopa.gov.it/ | 2026-12-31 | Pagamenti scolastici | annuale o a evento |
| SRC-SCRUTINI | D.Lgs. 62/2017, DPR 122/2009 e ordinanze annuali | Repubblica italiana / MIM | testi e ordinanze vigenti | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2017-04-13;62 | 2026-12-31 | Valutazione, scrutini ed esami | annuale o a evento |
| SRC-INCLUSIONE | Legge 104/1992, D.Lgs. 66/2017, DI 182/2020 e s.m.i., Legge 170/2010 | Repubblica italiana / MIM | testi vigenti | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2017-04-13;66 | 2026-12-31 | PEI, PDP e GLO | annuale o a evento |
| SRC-PCTO | Legge 107/2015, DM 774/2019, D.Lgs. 81/2008 e disposizioni vigenti | Repubblica italiana / MIM | testi vigenti | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:legge:2015-07-13;107 | 2026-12-31 | Formazione scuola-lavoro e sicurezza | annuale o a evento |
| SRC-CONTABILITA | DI 129/2018, D.Lgs. 36/2023 e norme SdI applicabili | MIM / Repubblica italiana | testi vigenti | https://www.normattiva.it/ | 2026-12-31 | Contabilità, acquisti, fatturazione | annuale o a evento |
| SRC-TRASPARENZA | D.Lgs. 33/2013, Legge 241/1990, D.Lgs. 24/2023 e delibere ANAC | Repubblica italiana / ANAC | testi vigenti | https://www.anticorruzione.it/ | 2026-12-31 | Albo, trasparenza, accesso, whistleblowing | annuale o a evento |
| SRC-ORGANI | D.Lgs. 297/1994 e ordinanze elettorali vigenti | Repubblica italiana / MIM | testi vigenti | https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:1994-04-16;297 | 2026-12-31 | Organi collegiali ed elezioni | annuale o a evento |
| SRC-PERSONALE | D.Lgs. 297/1994, CCNL e ordinanze annuali graduatorie/supplenze | Repubblica italiana / MIM / ARAN | testi vigenti | https://www.aranagenzia.it/ | 2026-12-31 | Personale scolastico | annuale o a evento |
| SRC-LIBRI | Decreti e note MIM annuali adozioni libri di testo | MIM | annuale | https://www.istruzione.it/ | 2026-12-31 | Adozioni e tetti di spesa | annuale o a evento |
| SRC-PDND | Linee Guida AgID interoperabilità e PDND | AgID | testo vigente | https://www.agid.gov.it/it/infrastrutture/piattaforma-digitale-nazionale-dati | 2026-12-31 | Interoperabilità e ANPR | annuale o a evento |
| SRC-AI | Regolamento (UE) 2024/1689 | Unione europea | 2024-06-13 | https://eur-lex.europa.eu/legal-content/IT/TXT/?uri=CELEX%3A32024R1689 | 2026-12-31 | Sistemi di IA, se introdotti | annuale o a evento |

## Criteri comuni di accettazione

- Requisito `disponibile`: percorso principale, eccezioni, test negativo di autorizzazione, isolamento tenant e audit senza contenuti sensibili.
- Scadenze, retention, export, cancellazione e ripristino verificati quando applicabili.
- Integrazioni: contract test/mock e, prima della produzione, evidenza sandbox/accreditamento completata.
- Accessibilità: controlli automatici/statici e verifica manuale tastiera/tecnologie assistive sui percorsi principali, inclusi documenti generati.
- Eccezioni esplicite, motivate, autorizzate e auditabili.
- Formulazioni ammesse: “controllo implementato e verificato da test”, “predisposto, attivazione subordinata a…”, “requisito a carico scuola/fornitore”. Formulazioni non ammesse senza evidenza formale: “conforme”, “certificato”, “accreditato”, “a norma”, “garantisce”.


## NM-GEN — Requisiti trasversali

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-GEN-01 isolamento tenant; NM-GEN-02 autorizzazioni server-side; NM-GEN-03 audit minimizzato; NM-GEN-04 configurazione ereditata; NM-GEN-05 backup/ripristino; NM-GEN-06 accessibilità |
| Stato e responsabilità | disponibile per controlli tecnici; obblighi organizzativi a carico scuola/fornitore |
| Fonte | SRC-GDPR, SRC-CAD, SRC-OWASP, SRC-WCAG |
| Obbligo | Applicare minimizzazione, sicurezza, tracciabilità e accessibilità a ogni funzione; non dichiarare conformità senza evidenze formali. |
| Ruoli | Titolare scuola; responsabile fornitore se gestito; operatori per ruolo; superadmin solo piattaforma. |
| Scadenze | Revisioni a ogni modifica normativa/funzionale e almeno a inizio anno scolastico. |
| Workflow | Configurazione, uso per ruolo, eccezioni motivate, esportazione, archiviazione/cancellazione. |
| Documenti ed evidenze | Registro trattamenti, DPIA se richiesta, manuali, evidenze test e audit. |
| Firme e presa visione | Presa visione/firma solo se prevista dalla funzione e con metodo dichiarato. |
| Conservazione | Retention per classe documentale definita dalla scuola; export e cancellazione controllati. |
| Privacy/GDPR | Base giuridica, finalità, diritti, DPA e minimizzazione. |
| Sicurezza e audit | Tenant, permessi, CSRF, sessioni, cifratura in transito, backup, log senza contenuti sensibili. |
| Accessibilità | WCAG 2.2 AA come obiettivo tecnico; test tastiera e tecnologie assistive. |
| Integrazioni | Solo integrazioni configurate e autorizzate. |
| Differenze | Applicabilità diversa per statale, paritaria, privata e ordine. |
| Accettazione e test | Test positivi/negativi, isolamento, audit, retention/export/ripristino. |

## NM-ID — Identità, SPID/CIE/eIDAS, MFA e passkey

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-ID-01 account locale/invito; NM-ID-02 MFA/passkey/recovery/sessioni; NM-ID-03 SPID/CIE/eIDAS |
| Stato e responsabilità | account/MFA/passkey disponibili; SPID/CIE/eIDAS predisposti non attivi |
| Fonte | SRC-CAD, SRC-SPID, SRC-CIE, SRC-EIDAS, SRC-GDPR |
| Obbligo | Identificare utenti con livello proporzionato; servizi online scolastici valutano SPID/CIE secondo applicabilità. |
| Ruoli | Utente, segreteria per abilitazione, scuola titolare, provider identità esterno. |
| Scadenze | Scadenza inviti, revoca immediata cessazioni, revisione accessi periodica. |
| Workflow | Invito, attivazione, MFA/passkey, recupero, revoca sessioni/credenziali. |
| Documenti ed evidenze | Evidenza abilitazione, audit login/revoche senza segreti. |
| Firme e presa visione | Firma elettronica distinta dall’autenticazione. |
| Conservazione | Account e log secondo retention scuola; segreti solo hash/cifrati. |
| Privacy/GDPR | Attributi minimi, niente profilazione. |
| Sicurezza e audit | Rate limit, sessioni revocabili, WebAuthn, codici recupero monouso hashati. |
| Accessibilità | Alternative accessibili a biometria e codici. |
| Integrazioni | Gateway identità predisposto, non attivo senza registrazione/test. |
| Differenze | Minori, tutori e personale possono richiedere flussi diversi. |
| Accettazione e test | Test login, MFA, recovery, passkey negativi, revoca e isolamento. |

## NM-SEG — Segreteria, iscrizioni, fascicoli e SIDI/ANS

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-SEG-01 anagrafiche/relazioni; NM-SEG-02 fascicoli/workflow; NM-SEG-03 SIDI/ANS |
| Stato e responsabilità | anagrafiche/workflow disponibili; SIDI predisposto non attivo |
| Fonte | SRC-SIDI, SRC-MIM-DATI, SRC-GDPR |
| Obbligo | Gestire iscrizioni, trasferimenti e fascicoli con dati corretti e flussi ministeriali applicabili. |
| Ruoli | Segreteria, dirigente, famiglie/studenti, MIM per flussi. |
| Scadenze | Termini iscrizioni/trasferimenti e note annuali MIM. |
| Workflow | Domanda, verifica, accettazione, formazione classi, trasferimento, archiviazione. |
| Documenti ed evidenze | Domande, documenti, ricevute, storico e export. |
| Firme e presa visione | Presa visione/firma secondo atto. |
| Conservazione | Fascicolo secondo massimario/manuale scuola. |
| Privacy/GDPR | Minimizzazione documenti, diritti e rettifica. |
| Sicurezza e audit | Accesso per ruolo/plesso, audit, import validato. |
| Accessibilità | Moduli chiari e alternative assistite. |
| Integrazioni | Riferimenti ministeriali locali; SIDI predisposto non attivo senza abilitazione. |
| Differenze | Statali/paritarie/private e ordini con flussi diversi. |
| Accettazione e test | Test import, duplicati, relazioni, trasferimenti, export e isolamento. |

## NM-VAL — Registro, valutazioni, scrutini, pagelle, esami e certificazioni

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-VAL-01 registro/presenze; NM-VAL-02 valutazioni; NM-VAL-03 scrutini/pagelle; NM-VAL-04 esami/certificazioni |
| Stato e responsabilità | registro/valutazioni/scrutini base disponibili; esami/certificazioni workflow anteprima |
| Fonte | SRC-SCRUTINI, SRC-GDPR |
| Obbligo | Registrare attività, presenze e valutazioni; deliberare e pubblicare esiti secondo regole vigenti. |
| Ruoli | Docenti, consiglio, dirigente, segreteria, studenti/famiglie destinatari. |
| Scadenze | Calendario scolastico, periodi, scrutini ed esami annuali. |
| Workflow | Lezione/appello, valutazione, proposta, scrutinio, approvazione, pubblicazione, riesame. |
| Documenti ed evidenze | Registro, verbali, pagelle, certificazioni e storico modifiche. |
| Firme e presa visione | Firma lezione/verbale secondo valore richiesto; presa visione esiti. |
| Conservazione | Atti scolastici secondo retention applicabile. |
| Privacy/GDPR | Pubblicazione solo a interessati; note riservate separate. |
| Sicurezza e audit | Permessi classe/materia, audit modifiche, pubblicazione controllata. |
| Accessibilità | Documenti leggibili e alternative accessibili. |
| Integrazioni | SIDI/esiti predisposti se applicabili. |
| Differenze | Ordine, indirizzo e tipologia modificano criteri e documenti. |
| Accettazione e test | Test appello, valutazioni, generazione scrutini, pubblicazione e accessi negativi. |

## NM-INC — Inclusione PEI/PDP/GLO e dati riservati

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-INC-01 PEI/PDP/GLO; NM-INC-02 condivisione riservata; NM-INC-03 revisioni |
| Stato e responsabilità | workflow riservato disponibile; modelli verticali completi pianificati |
| Fonte | SRC-INCLUSIONE, SRC-GDPR |
| Obbligo | Definire misure, responsabilità e revisioni con accesso strettamente autorizzato. |
| Ruoli | GLO, docenti, famiglia, dirigente, professionisti autorizzati. |
| Scadenze | Scadenze PEI/PDP e revisioni previste. |
| Workflow | Raccolta, redazione, approvazione, attuazione, revisione, archiviazione. |
| Documenti ed evidenze | PEI/PDP, verbali GLO, allegati riservati e storico. |
| Firme e presa visione | Firme/presa visione dei soggetti previsti. |
| Conservazione | Retention sanitaria/scolastica definita da scuola e norme applicabili. |
| Privacy/GDPR | Dati particolari: minimizzazione, base giuridica, DPIA/valutazione rischi. |
| Sicurezza e audit | Visibilità riservata forzata, allegati restricted, audit accessi/download. |
| Accessibilità | Documenti e incontri accessibili. |
| Integrazioni | Nessuna condivisione esterna automatica. |
| Differenze | Ordine e situazione individuale determinano contenuto. |
| Accettazione e test | Test visibilità famiglia/docente, allegati restricted e isolamento. |

## NM-COM — Comunicazioni, circolari, colloqui e notifiche

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-COM-01 comunicazioni; NM-COM-02 presa visione; NM-COM-03 colloqui; NM-COM-04 notifiche |
| Stato e responsabilità | comunicazioni/colloqui disponibili; push predisposta |
| Fonte | SRC-GDPR, SRC-AGID-ACCESS |
| Obbligo | Comunicare a destinatari corretti con evidenza e canali proporzionati. |
| Ruoli | Segreteria/docenti mittenti; famiglie/studenti/personale destinatari. |
| Scadenze | Scadenze circolari, colloqui e preavvisi. |
| Workflow | Bozza, pubblicazione, presa visione, sollecito, archiviazione. |
| Documenti ed evidenze | Testo, destinatari, letture, prenotazioni. |
| Firme e presa visione | Presa visione distinta da consenso/firma. |
| Conservazione | Retention comunicazioni secondo manuale scuola. |
| Privacy/GDPR | Niente dati sensibili in push/lockscreen; digest e minimizzazione. |
| Sicurezza e audit | Destinatari validati, audit, anti-spam/rate limit. |
| Accessibilità | Testo semplice, alternative a notifiche. |
| Integrazioni | PEC/push predisposti; invii esterni subordinati a configurazione. |
| Differenze | Destinatari per ordine/classe/plesso/ruolo. |
| Accettazione e test | Test visibilità classe, presa visione, colloqui e payload generici. |

## NM-DID — Didattica digitale, materiali, consegne e libri

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-DID-01 materiali/consegne; NM-DID-02 feedback; NM-LIB-01 adozioni; NM-LIB-02 biblioteca/comodato |
| Stato e responsabilità | workflow didattica/libri disponibile; integrazioni predisposte |
| Fonte | SRC-LIBRI, SRC-GDPR, SRC-WCAG |
| Obbligo | Supportare attività didattiche e adozioni/prestiti con diritti e accessibilità. |
| Ruoli | Docenti, studenti, famiglie, segreteria/biblioteca. |
| Scadenze | Adozioni annuali, consegne, prestiti/restituzioni. |
| Workflow | Pubblicazione, consegna, feedback, adozione, prestito, restituzione. |
| Documenti ed evidenze | Materiali, consegne, elenchi ISBN, copie e storico. |
| Firme e presa visione | Presa visione consegne/regolamenti se richiesta. |
| Conservazione | Materiali e consegne secondo finalità didattica. |
| Privacy/GDPR | Account minori, contenuti e metadati minimizzati. |
| Sicurezza e audit | Permessi classe/materia, file verificati, audit. |
| Accessibilità | Materiali accessibili e alternative. |
| Integrazioni | Moodle/Google/Microsoft predisposti non attivi. |
| Differenze | Ordine/indennità e tetti adozione variabili. |
| Accettazione e test | Test workflow, allegati, visibilità, libri e scadenze. |

## NM-PCTO — PCTO/Formazione scuola-lavoro, orientamento e progetti

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-PCTO-01 convenzioni/progetti; NM-PCTO-02 ore/tutor; NM-PCTO-03 sicurezza/valutazione |
| Stato e responsabilità | workflow disponibile; attestazioni verticali anteprima |
| Fonte | SRC-PCTO, SRC-GDPR |
| Obbligo | Gestire percorsi, tutor, ore, sicurezza e valutazione secondo disposizioni vigenti. |
| Ruoli | Scuola, tutor interno/esterno, studente/famiglia, soggetto ospitante. |
| Scadenze | Ore e scadenze per indirizzo/anno; formazione sicurezza preventiva. |
| Workflow | Progetto, convenzione, avvio, registro ore, valutazione, attestazione. |
| Documenti ed evidenze | Convenzione, piano, presenze, valutazioni, attestati. |
| Firme e presa visione | Firme convenzione/presenze secondo atto. |
| Conservazione | Fascicolo percorso secondo retention scuola. |
| Privacy/GDPR | Dati studente minimizzati verso ospitante. |
| Sicurezza e audit | Accesso ristretto, audit, allegati protetti. |
| Accessibilità | Documenti e percorsi accessibili. |
| Integrazioni | Export/flussi ministeriali se applicabili e abilitati. |
| Differenze | Monte ore e obblighi variano per percorso. |
| Accettazione e test | Test ore, stati, partecipanti, allegati e isolamento. |

## NM-SER — Servizi: mensa, trasporto, pre/post scuola, uscite e convitto

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-SER-01 iscrizioni servizi; NM-SER-02 presenze/quote; NM-SER-03 autorizzazioni/diete |
| Stato e responsabilità | workflow disponibile; regole locali da configurare |
| Fonte | SRC-GDPR, SRC-CAD |
| Obbligo | Gestire servizi con autorizzazioni, sicurezza e quote trasparenti. |
| Ruoli | Segreteria, famiglie, operatori, fornitori servizio. |
| Scadenze | Iscrizioni, rinnovi, uscite e scadenze quote. |
| Workflow | Iscrizione, autorizzazione, presenza, addebito, variazione/cessazione. |
| Documenti ed evidenze | Elenchi, deleghe, presenze, ricevute. |
| Firme e presa visione | Autorizzazioni/deleghe firmate o prese in carico. |
| Conservazione | Retention servizio e contabile separata. |
| Privacy/GDPR | Diete/allergie dati sanitari: codici e accesso minimo. |
| Sicurezza e audit | Ruoli servizio, audit, export controllati. |
| Accessibilità | Menu/informazioni accessibili. |
| Integrazioni | Pagamenti/fornitori predisposti. |
| Differenze | Servizi e regole locali/contrattuali variabili. |
| Accettazione e test | Test workflow, quote, autorizzazioni e visibilità. |

## NM-PAG — Rette, quote, Pago in Rete/pagoPA e rimborsi

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-PAG-01 avvisi/quote; NM-PAG-02 riconciliazione; NM-PAG-03 PagoPA; NM-PAG-04 rimborsi |
| Stato e responsabilità | quote/workflow disponibili; PagoPA predisposto non attivo |
| Fonte | SRC-PAGOPA, SRC-CAD, SRC-CONTABILITA |
| Obbligo | Emettere avvisi, registrare pagamenti e riconciliare con tracciabilità. |
| Ruoli | Segreteria/contabilità, famiglie paganti, ente creditore, prestatori pagamento. |
| Scadenze | Scadenze rate, solleciti e chiusure contabili. |
| Workflow | Quota, avviso, pagamento, riconciliazione, sollecito, rimborso. |
| Documenti ed evidenze | Avvisi, ricevute, riconciliazioni, solleciti. |
| Firme e presa visione | Presa visione avvisi; firma solo atti specifici. |
| Conservazione | Retention fiscale/contabile applicabile. |
| Privacy/GDPR | Dati pagamento minimizzati, niente carte nel sistema. |
| Sicurezza e audit | Separazione compiti, audit importi/stati, export. |
| Accessibilità | Avvisi e ricevute accessibili. |
| Integrazioni | Pago in Rete/pagoPA predisposti non attivi senza adesione. |
| Differenze | Statali, paritarie e private hanno regimi diversi. |
| Accettazione e test | Test importi, transizioni, export, riconciliazione manuale e isolamento. |

## NM-DOC — Protocollo, PEC, firma, conservazione, albo e trasparenza

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-DOC-01 protocollo/documenti; NM-DOC-02 PEC; NM-DOC-03 firma; NM-DOC-04 conservazione; NM-DOC-05 albo/trasparenza/accesso/whistleblowing |
| Stato e responsabilità | workflow/documenti disponibili; servizi qualificati predisposti non attivi |
| Fonte | SRC-CAD, SRC-AGID-DOC, SRC-EIDAS, SRC-TRASPARENZA |
| Obbligo | Formare, protocollare, trasmettere, firmare, conservare e pubblicare atti secondo applicabilità. |
| Ruoli | Segreteria, dirigente, responsabile protocollo/conservazione, destinatari. |
| Scadenze | Termini protocollo, pubblicazione, accesso e conservazione. |
| Workflow | Creazione, classificazione, protocollo, invio PEC, firma, versamento, pubblicazione. |
| Documenti ed evidenze | Documento, metadati, ricevute PEC, evidenze firma/conservazione. |
| Firme e presa visione | Firma semplice distinta da qualificata; presa visione separata. |
| Conservazione | Massimario, classi e scarto autorizzato. |
| Privacy/GDPR | Pubblicazione minimizzata, oscuramenti, diritti. |
| Sicurezza e audit | Checksum allegati, classificazione, audit download. |
| Accessibilità | Atti pubblicati accessibili, PDF inclusi. |
| Integrazioni | PEC/firma/conservazione predisposti con fornitori qualificati. |
| Differenze | Obblighi PA principalmente statali; paritarie/private valutano applicabilità. |
| Accettazione e test | Test workflow, allegati, classificazione, export e accessi negativi. |

## NM-ORG — Organi collegiali, elezioni, delibere e PTOF

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-ORG-01 convocazioni/verbali; NM-ORG-02 delibere; NM-ORG-03 elezioni/votazioni |
| Stato e responsabilità | workflow disponibile; votazione elettronica formale pianificata |
| Fonte | SRC-ORGANI, SRC-TRASPARENZA, SRC-GDPR |
| Obbligo | Gestire organi, quorum, deliberazioni ed elezioni con evidenze. |
| Ruoli | Dirigente, organi, segreteria, elettori/componenti. |
| Scadenze | Convocazioni, elezioni e approvazioni periodiche. |
| Workflow | Convocazione, presenze, discussione, delibera, verbale, pubblicazione. |
| Documenti ed evidenze | Ordini del giorno, presenze, verbali, delibere, esiti. |
| Firme e presa visione | Firme verbali; voto segreto se previsto. |
| Conservazione | Atti collegiali secondo retention applicabile. |
| Privacy/GDPR | Dati elettori e voti minimizzati/segreti. |
| Sicurezza e audit | Accesso per organo, audit, allegati protetti. |
| Accessibilità | Convocazioni e verbali accessibili. |
| Integrazioni | Pubblicazione albo predisposta. |
| Differenze | Composizione e regole variano per tipologia/ordine. |
| Accettazione e test | Test workflow, partecipanti, allegati e visibilità. |

## NM-PER — Personale, presenze, assenze, supplenze, graduatorie e sicurezza

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-PER-01 personale/assegnazioni; NM-PER-02 assenze/supplenze; NM-PER-03 graduatorie/interpelli; NM-PER-04 formazione sicurezza |
| Stato e responsabilità | assegnazioni/workflow disponibili; graduatorie verticali anteprima |
| Fonte | SRC-PERSONALE, SRC-PCTO, SRC-GDPR |
| Obbligo | Gestire personale e sostituzioni secondo contratti, ordinanze e sicurezza lavoro. |
| Ruoli | Dirigente, segreteria, personale, supplenti, RSPP/figure sicurezza. |
| Scadenze | Assenze, convocazioni, graduatorie e formazione periodica. |
| Workflow | Assegnazione, assenza, ricerca supplente, nomina, presa servizio, chiusura. |
| Documenti ed evidenze | Contratti/atti, assenze, convocazioni, attestati. |
| Firme e presa visione | Firme/presa visione atti personale. |
| Conservazione | Fascicolo personale secondo retention applicabile. |
| Privacy/GDPR | Dati sanitari/assenza minimizzati e ristretti. |
| Sicurezza e audit | Ruoli ristretti, audit, allegati restricted. |
| Accessibilità | Comunicazioni personale accessibili. |
| Integrazioni | SIDI/personale predisposto se abilitato. |
| Differenze | Statali e non statali hanno regimi diversi. |
| Accettazione e test | Test assegnazioni, workflow, visibilità e isolamento. |

## NM-CON — Contabilità, bilancio, acquisti, fatture e inventario

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-CON-01 bilancio/quote; NM-CON-02 acquisti; NM-CON-03 SdI; NM-CON-04 inventario |
| Stato e responsabilità | workflow disponibile; contabilità formale/SdI predisposti |
| Fonte | SRC-CONTABILITA, SRC-CAD, SRC-GDPR |
| Obbligo | Gestire risorse, acquisti, fatture e beni con separazione compiti. |
| Ruoli | Dirigente, DSGA/contabilità, segreteria, fornitori, revisori. |
| Scadenze | Bilancio, chiusure, fatture e inventari periodici. |
| Workflow | Previsione, impegno/ordine, ricezione, fattura, pagamento, inventario. |
| Documenti ed evidenze | Bilancio, ordini, CIG/CUP, fatture, verbali inventario. |
| Firme e presa visione | Firme atti contabili secondo ruolo. |
| Conservazione | Retention fiscale/contabile applicabile. |
| Privacy/GDPR | Dati fornitori/personale minimizzati. |
| Sicurezza e audit | Separazione compiti, audit importi, export. |
| Accessibilità | Report accessibili. |
| Integrazioni | SdI predisposto non attivo senza canale/intermediario. |
| Differenze | DI 129/2018 principalmente statali; altri regimi per non statali. |
| Accettazione e test | Test workflow, importi, riferimenti, export e permessi. |

## NM-API — Report, API, webhook e interoperabilità

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-API-01 report aggregati; NM-API-02 API v1; NM-API-03 webhook; NM-API-04 PDND/ANPR |
| Stato e responsabilità | API/report/webhook disponibili; PDND/ANPR predisposti |
| Fonte | SRC-CAD, SRC-PDND, SRC-GDPR |
| Obbligo | Esporre dati minimi e aggregati con autenticazione, scope e tracciabilità. |
| Ruoli | Amministrazione scuola, integratori autorizzati, fornitori. |
| Scadenze | Scadenza token, rotazione segreti, revisione accessi. |
| Workflow | Creazione token/webhook, uso, rate limit, revoca, retry consegne. |
| Documenti ed evidenze | OpenAPI, audit token/webhook, report. |
| Firme e presa visione | Non applicabile salvo atti specifici. |
| Conservazione | Log API/webhook minimizzati e retention definita. |
| Privacy/GDPR | Aggregazione/minimizzazione; niente dettagli sensibili webhook. |
| Sicurezza e audit | Token hashati, scope, scadenza, rate limit, HMAC, anti-SSRF. |
| Accessibilità | Documentazione API leggibile. |
| Integrazioni | PDND/ANPR predisposti non attivi senza adesione/base giuridica. |
| Differenze | Finalità e dati variano per integrazione. |
| Accettazione e test | Test scope, scadenza/revoca, paginazione, rate limit, webhook queue e isolamento. |

## NM-APP — App unica, PWA, offline e notifiche

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-APP-01 PWA; NM-APP-02 selettore scuola/ruolo; NM-APP-03 offline sicuro; NM-APP-04 push; NM-APP-05 app native |
| Stato e responsabilità | PWA disponibile; app native/store esterni non completati |
| Fonte | SRC-AGID-ACCESS, SRC-WCAG, SRC-GDPR |
| Obbligo | Consentire accesso multi-scuola con cache e notifiche sicure. |
| Ruoli | Utenti multi-scuola, famiglie, studenti, personale. |
| Scadenze | Aggiornamenti controllati e revoca dispositivi/sessioni. |
| Workflow | Installazione, login, selezione contesto, uso, aggiornamento, logout/revoca. |
| Documenti ed evidenze | Manifest, service worker, audit sessioni/push. |
| Firme e presa visione | Non applicabile. |
| Conservazione | Cache solo asset statici; dati autenticati non memorizzati. |
| Privacy/GDPR | Push generiche senza voti/note/salute. |
| Sicurezza e audit | CSP, asset locali, sessioni revocabili, passkey. |
| Accessibilità | Desktop/mobile, tastiera, focus, tema, target touch. |
| Integrazioni | Push predisposta; store nativi esterni. |
| Differenze | Ruoli e scuole multiple nello stesso account. |
| Accettazione e test | Test manifest, icone, SW, offline, CSP, tema e sessioni. |

## NM-BKP — Backup, disaster recovery e ripristini verificati

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-BKP-01 archivio unico; NM-BKP-02 allegati; NM-BKP-03 verifica; NM-BKP-04 ripristino selettivo; NM-BKP-05 RPO/RTO/retention |
| Stato e responsabilità | controlli applicativi disponibili; copie separate/prove operative organizzative |
| Fonte | SRC-GDPR, SRC-ISO27001, SRC-OWASP |
| Obbligo | Proteggere disponibilità e integrità con backup verificabili e ripristini isolati. |
| Ruoli | Superadmin, amministratore scuola per export proprio tenant, fornitore/hosting. |
| Scadenze | Frequenza backup/verifica, retention, RPO/RTO obiettivi. |
| Workflow | Export, cifratura opzionale, verifica, anteprima, conferma forte, ripristino, rollback. |
| Documenti ed evidenze | Manifest, checksum, conteggi, registro operazioni, snapshot pre-ripristino. |
| Firme e presa visione | Conferma forte per ripristini. |
| Conservazione | Retention copie e cancellazione sicura secondo politica. |
| Privacy/GDPR | Archivi contengono dati personali: cifratura e custodia separata raccomandate. |
| Sicurezza e audit | Checksum, whitelist, allegati verificati, revoca token/sessioni a ripristino completo. |
| Accessibilità | Procedure e messaggi chiari. |
| Integrazioni | Copie esterne/hosting a carico organizzazione. |
| Differenze | Tenant ripristinabile per codice meccanografico senza toccare altri. |
| Accettazione e test | Test export cifrato, verifica, ripristino tenant/piattaforma, allegati e isolamento. |

## NM-SEC — Sicurezza, hosting, supply chain, ACN/ISO e IA

| Campo | Contenuto |
| --- | --- |
| Requisiti | NM-SEC-01 sicurezza applicativa; NM-SEC-02 hosting condiviso; NM-SEC-03 dipendenze/release; NM-SEC-04 pen test; NM-SEC-05 ACN/ISO; NM-AI-01 IA controllata |
| Stato e responsabilità | controlli applicativi disponibili; pen test/hosting/ACN/ISO esterni |
| Fonte | SRC-OWASP, SRC-ISO27001, SRC-ACN, SRC-AI, SRC-GDPR |
| Obbligo | Ridurre rischi tecnici e organizzativi senza dichiarazioni non supportate. |
| Ruoli | Superadmin, fornitore, scuola, revisori esterni. |
| Scadenze | Aggiornamenti librerie, vulnerabilità, pen test e revisioni periodiche. |
| Workflow | Hardening, monitoraggio, incident response, aggiornamento/rollback, revisione. |
| Documenti ed evidenze | Postura sicurezza, CI, checksum release, audit, rapporti esterni. |
| Firme e presa visione | Firma release futura; approvazioni modifiche critiche. |
| Conservazione | Log e rapporti secondo retention sicurezza. |
| Privacy/GDPR | DPIA, incident response, minimizzazione log. |
| Sicurezza e audit | CSP/header, asset locali, dipendenze aggiornate, backup, least privilege. |
| Accessibilità | Sicurezza non deve escludere utenti; alternative accessibili. |
| Integrazioni | Hosting qualificato/ACN solo con evidenze esterne. |
| Differenze | Shared hosting, cloud gestito e PA hanno requisiti diversi. |
| Accettazione e test | CI, test sicurezza, CSP, asset locali, aggiornamenti e rollback. |

## Manutenzione della matrice

- Revisione programmata a settembre e giugno e a ogni nuova ordinanza, decreto, linea guida o specifica tecnica rilevante.
- Aggiornare registro fonti, data di verifica, ID interessati, stato e test collegati nella stessa pull request.
- Retention, scarto e conservazione a norma dipendono da massimari, manuali e contratti della scuola/fornitore: la matrice non li sostituisce.

