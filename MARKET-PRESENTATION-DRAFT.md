# Brouillon de présentation — Market Jeedom

> Document de préparation uniquement. Ne pas publier sans relecture et confirmation des champs marqués « à confirmer ».

- **Nom :** Sector Alarm
- **ID :** `sectoralarm`
- **Description :** Plugin communautaire pour consulter l’état des centrales Sector Alarm, découvrir les périphériques pris en charge, utiliser les commandes d’alarme et gérer les photos des caméras compatibles depuis Jeedom.
- **Langages :** PHP, JavaScript et Python.
- **Daemon :** pas de daemon dédié.
- **Dépendances installées par le plugin :** aucune annoncée ; consulter les prérequis Python/PHP et l’utilitaire `timeout`.
- **Tâches planifiées :** méthodes de synchronisation périodique gérées par Jeedom.
- **Panel :** oui, Desktop et Mobile.
- **Prix :** gratuit sur le Market.
- **Soutien facultatif :** [Liberapay — jerome-73](https://liberapay.com/jerome-73/), sans avantage ni contrepartie liée au don.
- **Dépôt :** `https://github.com/jerome-73/jeedom-plugin-sectoralarm` (privé ou public à confirmer avant publication).
- **Documentation :** URL Jeedom préparées dans le manifeste ; publication de la documentation à organiser.
- **Auteur affiché :** `jerome-73`.
- **Version de préparation :** 0.8.0 ; aucune version Market publiée.

## Périmètre et précautions

Le plugin communautaire communique avec le service distant Sector Alarm. Les capacités et états disponibles dépendent du compte et des réponses de l’API. Les commandes d’alarme peuvent agir sur une installation réelle. Les photos archivées sont gérées localement dans Jeedom.

Les résultats de validation de la version 0.7.1 sur Jeedom TEST ont été rapportés par le responsable du projet. Aucune qualification Market de la version 0.8.0 n’a été exécutée.
