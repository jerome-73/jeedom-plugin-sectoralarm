# Prérequis techniques de Sector Alarm

Le manifeste de la série 0.8.x déclare Jeedom 4.3 comme version minimale. Les composants ci-dessous sont utilisés par le code du plugin. Ils ne sont pas installés automatiquement par le plugin ; leur présence dépend de l’installation Jeedom.

| Composant | Usage |
| --- | --- |
| Python 3, avec la bibliothèque standard | Client de l’API Sector Alarm. PHP lance le client via `proc_open`. |
| PHP en ligne de commande et utilitaire `timeout` prenant en charge `--kill-after` | Lancement et supervision du worker photo. Le code utilise `exec` pour démarrer le worker et `proc_open` pour superviser une capture. |
| Extension PHP mbstring | Affichage du statut en cas d’erreur du worker photo. |
| Extension PHP ZIP (`ZipArchive`) | Export des archives photo. |
| Extension PHP OpenSSL avec AES-256-GCM | Chiffrement et déchiffrement du PIN mémorisé. |

## Zoom de la galerie Desktop

La modale charge la distribution UMD de [Panzoom 4.6.2](https://github.com/timmywil/panzoom/releases/tag/4.6.2), extraite du [paquet npm officiel](https://registry.npmjs.org/@panzoom/panzoom/-/panzoom-4.6.2.tgz). Son intégrité SHA-512 a été vérifiée contre les métadonnées npm avant extraction.

- Fichier livré `desktop/js/vendor/panzoom.min.js`, SHA-256 `3ce354ef7b493efb62a4d4acaaf86fa2d6027eb629857a4e144041de1a112c1e`.
- Licence MIT livrée dans `desktop/js/vendor/panzoom.LICENSE.txt`.

La galerie charge le fichier embarqué. Aucun CDN ni gestionnaire de paquets JavaScript n’est nécessaire sur l’instance Jeedom.
