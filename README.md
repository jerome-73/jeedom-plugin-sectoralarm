# Sector Alarm pour Jeedom

Plugin communautaire en français pour intégrer des installations Sector Alarm à Jeedom. Il permet de consulter l’état des centrales, de découvrir les périphériques pris en charge et de gérer les commandes d’alarme depuis Jeedom.

## Fonctionnalités

- Suivi de l’état des centrales et des informations disponibles pour leurs périphériques.
- Mode centrale seule pour une installation sans découverte des périphériques.
- Armement total, armement partiel et désarmement selon les droits Jeedom et le mode PIN configuré.
- Pour les caméras compatibles, demande de photo et galerie d’archives locales sur Desktop et Mobile. Les actions d’administration et la consultation des photos sont contrôlées par les droits Jeedom.

## Prérequis

Le manifeste déclare Jeedom 4.3 comme version minimale. Les fonctions disponibles dépendent de l’installation Sector Alarm et de la configuration de Jeedom. Le client communique avec l’API distante Sector Alarm. Les archives photo sont gérées localement par le plugin.

Consulte les [prérequis techniques](docs/prerequis.md) pour Python, PHP et les composants utilisés par le worker photo, les exports et le PIN mémorisé.

## État du projet

Le tag `v0.5.0` identifie une version interne testée sur Jeedom. La préparation du dépôt public et de la distribution via le Market Jeedom est en cours.

- [Changelog 0.5.x](docs/changelog-0.5.md)
- [Changelog 0.4.x](docs/changelog-0.4.md)

## Licence

Le code propre au plugin est sous [GPL-3.0-or-later](LICENSE). Les mentions applicables au logiciel tiers embarqué figurent dans [NOTICE](NOTICE).
