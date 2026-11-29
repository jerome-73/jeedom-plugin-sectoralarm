# Changelog Sector Alarm — branche 0.3

Historique des changements implémentés, regroupés par version et catégorie. Les versions expérimentales sont identifiées ; les préparations non livrées, résultats de tests et décisions figurent dans le journal global de développement (hors package).

## 0.3.27

### Améliorations

- Suppression du bloc API redondant au-dessus de l'objet parent, commande sector_name conservée.

## 0.3.26

### Améliorations

- Label V2 puis Legacy prioritaire sur GetPanel ; commande sector_name et renommage rapide préservé lors de synchronisation.

## 0.3.25

### Ajouts

- Nom Jeedom éditable, nom Sector Alarm et restauration volontaire ; priorité aux libellés humains.

## 0.3.24

### Ajouts

- Caméras : SupervisionAlarm/Active/Bypass, online et connection_status ; moyennes d'humidité par zone sur centrale.

### Améliorations

- Booléens explicites uniquement, diagnostic humidity_averages et masquage de données personnelles.

## 0.3.23

### Ajouts

- Suppression centrale en cascade contrôlée, namespace de stockage dédié ; conservation des objets parents et des autres installations.

### Correctifs

- Ajout des commandes info manquantes lors de découverte sans supprimer l'existant.

## 0.3.22

### Améliorations

- Normalisation multi-source, observations datées, Capabilities/UseLegacyHomeScreen, suivi des endpoints, SMARTSIREN, température/humidité selon mesures explicites ; diagnostic enrichi.

## 0.3.21

### Correctifs

- Collision MySQL name-objectId : contrôle d'unicité natif cohérent lors de découverte, création et renommage.

## 0.3.20

### Améliorations

- Agrégation par identité matérielle, routes housecheck corrigées, mémoire des endpoints/variantes, mesures par source, rafraîchissement ciblé et reprise par série ; connexion uniquement explicite.

## 0.3.19

### Correctifs

- Contrastes des noms et panneaux en thème sombre avec variables Jeedom.

## 0.3.18

### Ajouts

- Diagnostic JSON temporaire assaini par endpoint lors de découverte manuelle.

### Correctifs

- Classification par type matériel et commandes limitées aux capacités et valeurs reçues.

## 0.3.17

### Ajouts

- Fenêtre Santé fondée sur les valeurs locales ; états En ligne/Hors ligne/Inconnu/Désactivé ; commande Connexion.

### Améliorations

- Extraction humidité et connectivité explicite ; suppression des contrôles état redondants.

## 0.3.16

### Améliorations

- Barre d'actions de commandes centrale regroupée et responsive.

## 0.3.15

### Ajouts

- Tri des commandes via SortableJS et cmd.order ; contrôle serveur de la liste ; icônes d'action homogènes.

## 0.3.14

### Correctifs

- Réparation centrale via lecture persistée cmd::byEqLogicId, vérification des sept commandes, types/templates corrigés sans perte des ID ; notification des commandes recréées.

## 0.3.13

### Ajouts

- Suppression individuelle et réparation des commandes de centrale ; objets parents hiérarchiques et actions groupées séparées.

## 0.3.12

### Ajouts

- Suppression individuelle des commandes périphériques, exclusion de la recréation automatique et restauration explicite.

### Correctifs

- Filtrage des températures zéro lors de création/réinitialisation ; repli sur autre mesure non nulle, conservation des historiques existants.

## 0.3.11

### Correctifs

- Purge native des historiques via history::removes compatible Jeedom 4.6.x.

## 0.3.10

### Ajouts

- Actions groupées Tout rendre visible/Tout masquer et affectation à un objet parent, périmètre par centrale.

### Améliorations

- Avertissement sur perte d'historique et changement d'ID lors de réinitialisation.

## 0.3.9

### Ajouts

- Réinitialisation des commandes après collecte préalable, confirmation et contrôle d'identité ; conserve l'équipement et ses paramètres.

## 0.3.8

### Ajouts

- Numéro de série, mesures température distinctes GetPanel/Legacy ; commandes numériques masquées par défaut.

### Correctifs

- Évite l'écrasement des températures entre sources ; migration non destructive.

## 0.3.7

### Améliorations

- Messages HTTP contextualisés : refus PIN/action, authentification, droits, réseau ; code HTTP affiché.

## 0.3.6

### Correctifs

- Clavier PIN indisponible : initialisation au clic sans chargement réseau différé.

## 0.3.5

### Correctifs

- Widget PIN systématique, suppression du rafraîchissement forcé perturbant Packery ; protection serveur conservée.

## 0.3.4

### Correctifs

- Empêche l'exécution directe sans PIN en retirant la classe execute des boutons protégés ; interception du clic.

## 0.3.3

### Ajouts

- Widgets PIN action/other desktop/mobile, clavier aléatoire chargé au clic, POST authentifié, migration des templates existants.

### Correctifs

- Abandon de la surcharge toHtml responsable de blocages ; configuration avancée native et retrait des boutons PIN de la configuration.

## 0.3.2

### Ajouts

- Première implémentation expérimentale du pavé PIN sur les actions, remplacée par la 0.3.3.

## 0.3.1

### Correctifs

- Tester réservé aux actions ; configuration avancée via jeeDialog avec repli jQuery UI.

## 0.3.0

### Ajouts

- Tableaux complets des commandes centrale/périphériques, configuration native cmd.configure, sauvegarde des métadonnées éditables avec contrôle d'appartenance.

