# Sector Alarm pour Jeedom

Le plugin relie une ou plusieurs centrales Sector Alarm à Jeedom. Il utilise le service distant Sector Alarm pour lire l’état disponible et exécuter les actions autorisées par le compte. Il s’agit d’un plugin communautaire, non officiel.

## Installation et mise à jour

Installez le plugin depuis le Market ou depuis une source Git autorisée, puis activez-le dans Jeedom. Après une mise à jour, vérifiez la configuration de chaque centrale et ouvrez le panel Sector Alarm. Les mises à jour peuvent créer les commandes standard manquantes et réparer certains modèles d’affichage sans supprimer les historiques ou les noms personnalisés.

## Ajouter une centrale

Dans le panel Sector Alarm, créez ou sélectionnez une centrale Jeedom et ouvrez ses paramètres. Renseignez l’adresse e-mail et le mot de passe Sector Alarm pour cette centrale. Ces identifiants sont propres à chaque équipement central.

Par défaut, le code PIN est demandé pour chaque action d’armement ou de désarmement. Le mode « Sans saisie de PIN » permet d’enregistrer un PIN chiffré sur l’instance Jeedom. Désactiver ce mode puis sauvegarder efface le PIN mémorisé. N’activez cette option que si les droits d’accès Jeedom et la protection du serveur le permettent.

Lancez la découverte pour associer la centrale distante et créer les équipements pris en charge. Si vous activez le mode centrale seule, le plugin lie la centrale sans découvrir ni mettre à jour les périphériques enfants.

## Centrales et périphériques

Le panel affiche les centrales, leur état connu et les périphériques découverts. Les commandes disponibles dépendent des données fournies par le service Sector Alarm et du type de matériel : armement total, armement partiel, désarmement et informations de périphériques.

Certains périphériques ne fournissent pas d’état de connexion direct. Dans ce cas, le panel peut afficher une estimation calculée à partir des dernières observations ; cette estimation n’est pas un état transmis par le matériel.

Les commandes, noms d’équipement et historiques restent gérés par Jeedom. La traduction de l’interface ne remplace pas les noms personnalisés déjà enregistrés.

## Photos des caméras

Pour les caméras prises en charge, une commande permet de demander une photo. Les photos archivées sont conservées localement par le plugin dans Jeedom et peuvent être consultées depuis les interfaces Desktop et Mobile. Les fonctions de téléchargement et de suppression sont disponibles dans les vues d’administration correspondantes.

La suppression des photos archivées est définitive. Vérifiez le périmètre affiché avant de confirmer une suppression globale depuis les paramètres de la centrale.

## Accès et sécurité

Réservez les paramètres de centrale et les fonctions d’administration aux utilisateurs Jeedom autorisés. Ne partagez pas de captures ou de journaux contenant des identifiants, PIN, jetons ou photos privées. Les actions d’alarme sont transmises au service Sector Alarm et peuvent agir sur une installation réelle : vérifiez la centrale sélectionnée avant toute action.

Le comportement dépend des capacités du compte et de l’API distante. Une erreur de connexion ne signifie pas que l’état réel de l’alarme a changé.

Le plugin est prévu pour être gratuit sur le Market. Le soutien à sa maintenance est facultatif : [Liberapay — jerome-73](https://liberapay.com/jerome-73/). Un don ne donne aucun avantage ni accès supplémentaire.

## Aide et signalement

Pour un problème, indiquez les versions du plugin et de Jeedom, le parcours effectué et le message observé. Expurgez les identifiants et les données privées. Consultez les pages [sécurité](security.md) et [prérequis techniques](prerequis.md).
