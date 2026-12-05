# Prérequis techniques de Sector Alarm

Le manifeste de la version 0.5.0 déclare Jeedom 4.3 comme minimum. Les composants ci-dessous sont utilisés par le code du plugin. Leur présence et leur compatibilité effective dépendent de l’installation Jeedom.

| Composant | Usage |
| --- | --- |
| Python 3, avec la bibliothèque standard | Client de l’API Sector Alarm. PHP lance le client via `proc_open`. |
| PHP en ligne de commande et utilitaire `timeout` prenant en charge `--kill-after` | Lancement et supervision du worker photo. Le code utilise `exec` pour démarrer le worker et `proc_open` pour superviser une capture. |
| Extension PHP mbstring | Affichage du statut en cas d’erreur du worker photo. |
| Extension PHP ZIP (`ZipArchive`) | Export des archives photo. |
| Extension PHP OpenSSL avec AES-256-GCM | Chiffrement et déchiffrement du PIN mémorisé. |

## Zoom de la galerie Desktop

La modale charge le fichier embarqué `desktop/js/vendor/panzoom.min.js`. Son en-tête le présente comme un module de compatibilité propre au plugin. Le chargement de la galerie utilise la copie livrée avec le plugin. La provenance du code et les mentions de licence restent à confirmer avant une distribution publique.
