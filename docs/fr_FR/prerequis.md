# Prérequis techniques

Le manifeste déclare Jeedom 4.3 comme version minimale. Le plugin ne lance pas d’installation automatique des outils ci-dessous.

| Composant | Utilisation |
| --- | --- |
| Python 3 et bibliothèque standard | Client qui communique avec le service distant Sector Alarm. |
| PHP en ligne de commande et utilitaire `timeout` avec `--kill-after` | Worker et supervision des demandes de photos. |
| Extension PHP mbstring | Traitement de certains messages d’état et diagnostics. |
| Extension PHP ZIP (`ZipArchive`) | Création d’exports d’archives photo. |
| Extension PHP OpenSSL avec AES-256-GCM | Chiffrement du PIN mémorisé sur l’instance. |

La présence des extensions dépend de l’installation Jeedom. L’API distante, les droits du compte et les équipements compatibles déterminent les fonctions disponibles. Aucun CDN ni gestionnaire de paquets JavaScript n’est nécessaire : Panzoom 4.6.2 est embarqué localement sous licence MIT.
