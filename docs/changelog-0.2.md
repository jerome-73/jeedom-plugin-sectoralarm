# Changelog Sector Alarm — branche 0.2

Historique des changements implémentés, regroupés par version et catégorie. Les versions expérimentales sont identifiées ; les préparations non livrées, résultats de tests et décisions figurent dans le journal global de développement (hors package).

## 0.2.14

### Ajouts

- Trois infos brutes raw_LowBattery, raw_BatteryLow, raw_BatteryLevel ; anciennes interprétations masquées sans purge.

### Améliorations

- Modales natives de sélection et suppression ; découverte séquentielle isolée.

## 0.2.13

### Ajouts

- Suppression de périphérique avec exclusion facultative de la redécouverte et réautorisation.

### Améliorations

- Identifiants strictement isolés par centrale, contrôle email/mot de passe ; choix de centrale et installation ; découverte séquentielle.

## 0.2.12

### Correctifs

- Formulaire Ajouter vierge, annulation des sélections asynchrones ; conservation des libellés complets sans découpe sur tirets.

## 0.2.11

### Ajouts

- Compte par centrale avec compatibilité historique ; onglets Paramètres/Périphériques ; action Rafraîchir ciblée par périphérique ; objet parent, visibilité et activation indépendants.

## 0.2.10

### Améliorations

- Fusion des noms Label/Name par série, protection des noms personnalisés, unicité dans l'objet ; découverte directe si centrale unique et notification native.

## 0.2.9

### Améliorations

- Commandes conditionnées par la catégorie et les données exploitables ; anciennes commandes sans données masquées sans perte d'historique ; détails dépliables.

## 0.2.8

### Correctifs

- Remplacement de eqLogic::byName() inexistant ; contrôle SQL paramétré des noms dans le même objet.

## 0.2.7

### Correctifs

- Collisions de noms des périphériques homonymes évitées sans écraser les équipements existants.

## 0.2.6

### Ajouts

- Découverte multi-sources GetPanel/GetTemperatures/housecheck, identité par numéro de série, choix de centrale et installation distante, association panel_id et diagnostic par source ; aucune suppression automatique.

## 0.2.4

### Ajouts

- Tableau des commandes et édition des paramètres autorisés ; inventaire des périphériques présents dans GetPanelStatus ; informations capteurs, batterie, température, humidité, état et référence image selon données disponibles. Actions d'alarme avec PIN.

