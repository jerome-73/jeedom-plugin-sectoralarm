# Sector Alarm pour Jeedom

Plugin communautaire non officiel pour relier des centrales Sector Alarm à Jeedom, consulter les états disponibles et utiliser les commandes prises en charge.

Documentation : [Français](docs/fr_FR/index.md) · [English](docs/en_US/index.md) · [Español](docs/es_ES/index.md)

<p align="center">
  <img src="plugin_info/sectoralarm_icon.png" alt="Logo Sector Alarm" width="160">
</p>

## Fonctionnalités

- Suivi des centrales et des informations disponibles pour leurs périphériques.
- Découverte des équipements pris en charge, avec un mode « centrale seule » si les périphériques ne doivent pas être découverts.
- Commandes d’armement total, d’armement partiel et de désarmement, selon les capacités du compte Sector Alarm et les droits Jeedom.
- Demande et consultation des photos des caméras compatibles, avec archives locales accessibles depuis Desktop et Mobile.
- Interface disponible en français, anglais et espagnol.

Les fonctions disponibles dépendent des réponses du service Sector Alarm et du matériel associé.

## Installation et prérequis

Le manifeste déclare Jeedom 4.3 comme version minimale. Certains composants PHP et système sont requis et ne sont pas installés automatiquement par le plugin. Consultez les [prérequis techniques](docs/prerequis.md).

La publication sur le Market est en préparation. En attendant, la branche `develop` est destinée aux essais sur une instance Jeedom de test. Pour l’installation depuis une source GitHub, consultez la [documentation Jeedom sur les plugins](https://doc.jeedom.com/core/4.6/fr_FR/plugin).

## Sécurité et données

Ce plugin peut transmettre des commandes qui agissent sur une installation d’alarme réelle. Vérifiez la centrale sélectionnée avant toute action. Les photos archivées sont conservées localement dans Jeedom ; leur suppression confirmée est définitive. Consultez la [politique de sécurité](SECURITY.md) et la documentation utilisateur avant utilisation.

## Projet

- [Historique des versions](CHANGELOG.md)
- [Changelog 0.8.x](docs/changelog-0.8.md)
- [Contribuer au projet](CONTRIBUTING.md)
- [Licence GPL-3.0-or-later](LICENSE)
- Développé par [`jerome-73`](https://github.com/jerome-73)
- Soutien facultatif : [Liberapay — jerome-73](https://liberapay.com/jerome-73/). Un don n’apporte aucun avantage ni accès supplémentaire.
