# Sector Alarm pour Jeedom — Présentation

- **Nom :** Sector Alarm
- **ID :** `sectoralarm`
- **Description :** Plugin communautaire pour consulter l’état des centrales Sector Alarm, découvrir les périphériques pris en charge, utiliser les commandes d’alarme et gérer les photos des caméras compatibles depuis Jeedom.
- **Langages :** PHP, JavaScript et Python.
- **Daemon :** pas de daemon dédié.
- **Dépendances installées par le plugin :** aucune annoncée ; consulter les prérequis d’exécution PHP/Python et l’utilitaire `timeout`.
- **Tâches planifiées :** synchronisation périodique gérée par Jeedom.
- **Panel :** oui, Desktop et Mobile.
- **Prix :** gratuit sur le Market.
- **Soutien facultatif :** [Liberapay — jerome-73](https://liberapay.com/jerome-73/), sans avantage ni contrepartie liée au don.
- **Dépôt :** [GitHub — jeedom-plugin-sectoralarm](https://github.com/jerome-73/jeedom-plugin-sectoralarm).
- **Documentation :** [documentation du plugin](https://github.com/jerome-73/jeedom-plugin-sectoralarm/tree/develop/docs).
- **Auteur :** `jerome-73`.
- **Version :** 0.8.0.

## Périmètre et précautions

Le plugin communautaire communique avec le service distant Sector Alarm. Les capacités et états disponibles dépendent du compte et des réponses de l’API. Les commandes d’alarme peuvent agir sur une installation réelle. Les photos archivées sont gérées localement dans Jeedom.
