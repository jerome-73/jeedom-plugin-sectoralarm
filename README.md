# Sector Alarm pour Jeedom

Plugin communautaire pour intégrer des installations Sector Alarm à Jeedom. L’interface est disponible en français, anglais et espagnol. Le plugin permet de consulter l’état des centrales, de découvrir les périphériques pris en charge et de gérer les commandes d’alarme depuis Jeedom.

## Fonctionnalités

- Suivi de l’état des centrales et des informations disponibles pour leurs périphériques.
- Mode centrale seule pour une installation sans découverte des périphériques.
- Armement total, armement partiel et désarmement selon les droits Jeedom et le mode PIN configuré.
- Pour les caméras compatibles, demande de photo et galerie d’archives locales sur Desktop et Mobile. Les actions d’administration et la consultation des photos sont contrôlées par les droits Jeedom.

## Prérequis

Le manifeste déclare Jeedom 4.3 comme version minimale. Les fonctions disponibles dépendent de l’installation Sector Alarm et de la configuration de Jeedom. Le client communique avec l’API distante Sector Alarm. Les archives photo sont gérées localement par le plugin.

Consulte la [documentation utilisateur](docs/fr_FR/index.md) et les [prérequis techniques](docs/prerequis.md) pour connaître les fonctions, les limites et les composants requis.

## État du projet

La série 0.8.x prépare la distribution via le Market Jeedom. Aucune version stable n’est publiée sur le Market à ce stade. La validation de la série 0.7.1 sur Jeedom TEST a été confirmée par le responsable du projet ; elle ne constitue pas une qualification de publication stable.

Le plugin sera proposé gratuitement sur le Market. Un soutien facultatif à sa maintenance pourra être effectué via Liberapay, sans contrepartie et sans conditionner l’accès au plugin.

[Soutenir le projet sur Liberapay](https://liberapay.com/jerome-73/).

- [Historique des versions](CHANGELOG.md)
- [Changelog 0.8.x](docs/changelog-0.8.md)

## Licence

Le code propre au plugin est sous [GPL-3.0-or-later](LICENSE). Les mentions applicables au logiciel tiers embarqué figurent dans [NOTICE](NOTICE).
