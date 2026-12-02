# Changelog Sector Alarm — branche 0.4

Historique des changements implémentés, regroupés par version et catégorie. Les versions expérimentales sont identifiées ; les préparations non livrées, résultats de tests et décisions figurent dans le journal global de développement (hors package).

## 0.4.65

### Correctifs

- Centralisation du code de zoom de la galerie Desktop, toujours inclus dans la réponse de la modale.

## 0.4.64

### Correctifs

- Lecture simultanée des sorties du client Python, délai maximal du processus et refus des réponses provenant d’un processus terminé en erreur.

## 0.4.63

### Correctifs

- Vérification des associations et du stockage avant la suppression native d’une centrale, afin de préserver ses commandes et historiques si la suppression est refusée.

## 0.4.62

### Correctifs

- Affichage de la version logicielle du plugin dans sa configuration Jeedom, à partir du manifeste installé.

## 0.4.61

### Correctifs

- Limitation de la largeur des tuiles dans le panneau Mobile Sector Alarm et retour à la ligne des messages longs.

## 0.4.60

### Ajouts

- Comptage réel des archives de centrale avant confirmation de suppression, caméras retirées incluses ; refus en cas d'échec du comptage.

### Améliorations

- Timeout HTTP photo 80 s maximum dans budget global 90 s ; modale actualisée toutes les 5 s, résumé hors modale adaptatif.

### Correctifs

- Filtrage de toutes les températures égales à zéro, y compris création/réparation et fraîcheur ; préservation des mesures valides et négatives, priorité V2 puis autres sources exploitables ; V2 interrogée aussi en refresh ciblé si connue.

## 0.4.59

### Améliorations

- Tester avec exécution native, types protégés dans UI/AJAX ; confirmation suppression et PIN conservés ; diagnostics de réception et refus des jobs.

### Correctifs

- Réparation non destructive par lecture persistée, contournement du cache obsolète ; référentiel par type et capacités observées, restauration des commandes manquantes, migration des types et commandes de base, respect des exclusions ordinaires.

## 0.4.58

### Améliorations

- Espacement icône/badge des centrales réduit en mode icônes, mode liste préservé ; retrait du bouton Fermer des jobs.

### Correctifs

- Confirmations à usage unique et nettoyage des anciennes modales, protection des suppressions concurrentes et changement de centrale ; évite le rejeu d'actions destructives.

## 0.4.57

### Correctifs

- Bouton Sauvegarder séparé du legend, pull-right natif, marge intérieure 15 px et disposition responsive.

## 0.4.56

### Améliorations

- Bouton Sauvegarder aligné à droite du titre, champs à gauche ; premier ajustement de débordement dans archive régénérée.

## 0.4.55

### Ajouts

- Sauvegarde dédiée des seuils 15–360/30–1440 min, écart 15 min, 1–3 collectes ; validation JS/PHP et infobulles.

### Améliorations

- Titre remonté, encarts compactés ; téléchargement avant suppression, aide à droite ; état API en infobulle, texte actif masqué en modale.

### Correctifs

- Sauvegarde locale de centrale existante indépendante des credentials invalides ; avertissement distinct, crons suspendus si compte non validé.

## 0.4.54

### Améliorations

- Polling adaptatif 5 s actif, 60 s vide, 10/15/30/60 s en pause ; suspension du résumé derrière modale et reprise immédiate ; titres et encarts compacts.

### Correctifs

- Vidage de la file au démarrage sans rejouer les jobs ; contrôle namespace unique par ID de centrale.

## 0.4.53

### Ajouts

- Images centrales via composant partagé et bibliothèque Jeedom ; bloc indépendant des champs.

### Améliorations

- Deux encarts archives/jobs, modale native de suivi et résumé, une lecture locale à 2 s.

## 0.4.52

### Ajouts

- Désarmement et activation partielle prioritaires, annulation des jobs et arrêt local de capture ; indicateur de suspension.

### Améliorations

- HTTP photo 150 s dans budget global 180 s, diagnostics enrichis ; contrôle activation totale local et distant ; coordination API, suspension/reprise des refreshs et verrou partagé.

### Correctifs

- Retrait de la classe Packery réservée au dashboard sur panneau plugin.

## 0.4.51

### Ajouts

- Suivi intégré dans Fonctions avancées, compteurs, caméra/état/attente/exécution, actualisation 2 s et manuelle.

### Améliorations

- File FIFO 5 demandes, inscription atomique, verrou exclusif, worker CLI immédiat et cron secours ; timeout global 180 s, pause 90 s après erreur, historique 30 jobs.

### Correctifs

- Caméras désactivées/hors ligne ignorées à l'inscription et avant capture, sans nouvelle temporisation ; état inconnu distinct.

## 0.4.50

### Correctifs

- Badge objet parent actualisé immédiatement en vue liste/icônes après affectation groupée, état sectorTree synchronisé et conflits préservés.

## 0.4.49

### Améliorations

- Notification temporaire native pour changement/restauration d'image, erreurs dans la modale.

## 0.4.48

### Améliorations

- Aperçu image réduit à 114 px.

### Correctifs

- Sélection d'image : transfert multipart natif après contrôles, aperçu après succès ; grille de modale non tronquée ; recherche harmonisée.

## 0.4.47

### Ajouts

- Image individuelle des périphériques via bibliothèque native Jeedom et uploadImage/removeImage ; aperçu, restauration et actualisation immédiate.

### Améliorations

- Tuiles centrales/périphériques suivant structure officielle Zigbee et getHumanName natif, badge et nom, sans sous-titre de type ni grille spécifique.

## 0.4.46

### Améliorations

- Modales jeeDialog prioritaires, titre périphérique rétabli, liste compacte centrale/périphériques, suppression des surcharges CSS inutiles.

## 0.4.45

### Améliorations

- Liste plus compacte, icônes de suppression homogènes, thèmes natifs des modales.

## 0.4.44

### Correctifs

- Vue liste périphériques alignée sur structure native ; fenêtre Santé sans bouton Fermer inférieur, croix native.

## 0.4.43

### Améliorations

- Groupes de boutons natifs btn-group, espacement et arrondis du thème.

## 0.4.42

### Améliorations

- Nom éditable en modale, vue liste native et modale centrée responsive ; retrait de Sauvegarder tout.

## 0.4.41

### Ajouts

- Tuiles de périphériques, recherche, vues icônes/liste et fiche en modale avec onglets.

### Correctifs

- Alignement du mode liste des centrales.

## 0.4.40

### Améliorations

- Titres Fonctions avancées et Liste des périphériques ; bouton Sauvegarder tout déplacé, libellé Sauvegarder des commandes.

## 0.4.39

### Améliorations

- Paramètres des périphériques en haut de l'onglet ; alignement actions archives et sauvegarde globale.

## 0.4.38

### Ajouts

- Export global ZIP des archives d'une centrale incluant caméras retirées, bouton masqué si comptage nul ou indisponible.

## 0.4.37

### Ajouts

- Téléchargement individuel sécurisé dans galerie desktop/mobile.

### Correctifs

- Actualisation native du widget après sauvegarde des catégories.

## 0.4.36

### Ajouts

- Sauvegarder tout, séquentiel, périmètre centrale et bilan des échecs.

### Améliorations

- Réactivation périphériques en sortie du mode centrale seule ; libellés et alignement identifiant.

## 0.4.35

### Améliorations

- Désactivation native des périphériques existants en mode centrale seule ; actions commandes alignées, badge objet parent natif.

## 0.4.34

### Améliorations

- Santé hiérarchique par centrale et familles, états locaux et compteurs ; actions périphériques et options harmonisées ; catégories natives centrales/périphériques.

## 0.4.33

### Ajouts

- Sous-onglets Paramètres/Commandes indépendants par périphérique, actions en haut.

## 0.4.32

### Améliorations

- Titre legend et alignement des options et paramètres.

### Correctifs

- Enchaînement des confirmations après fermeture effective ; section archives caméra masquée si vide.

## 0.4.31

### Améliorations

- Thème natif, arrondis des champs et commandes, PIN, recherche, galerie ; aide paramètres déplacée en infobulle.

### Correctifs

- Téléchargement ZIP : évite interception des liens blob par navigation AJAX Jeedom.

## 0.4.30

### Ajouts

- Export ZIP privé facultatif avant effacement caméra/centrale, confirmation distincte.

### Améliorations

- Libellés Nom/Type, identifiant centrale texte, Objet parent et aide des seuils harmonisés.

## 0.4.29

### Ajouts

- Onglets Paramètres/Commandes/Périphériques avec sauvegardes indépendantes, création limitée aux champs essentiels.

### Améliorations

- Types/sous-types natifs, champs Min/Max/Unité adaptés aux commandes, cartes/liste et recherche, onglets et retour natifs ; diagnostic manuel ouvert par défaut ; présence API sans confirmation radio distincte ; barre actions alignée.

## 0.4.28

### Améliorations

- Objet parent sans indentation dans valeur choisie ; onglet périphériques masqué en centrale seule ; confirmation allégée, aide mot de passe, formulaire compact, pastilles logical ID.

### Correctifs

- Refus d'un panel_id déjà lié à une autre centrale ; identifiant distant non éditable.

## 0.4.27

### Améliorations

- Confirmation de suppression selon présence de photos, comptage et chemin des archives conservées, journalisation et recomptage serveur.

### Correctifs

- La présence d'une réponse API identique ne renouvelle plus la fraîcheur ; indices de communication ou variations réelles uniquement. Unicité des noms de centrales et conflits dans objet.

## 0.4.26

### Ajouts

- Validation des identifiants à la création/modification, crons conditionnés à la validation.

### Améliorations

- Ordre par défaut des sept commandes centrales et couleurs neutres des actions d'armement.

### Correctifs

- Erreur MySQL 1054 preserveArchivesDuringRemoval : contexte de suppression non persisté ; logo transparent sans coins blancs.

## 0.4.25

### Ajouts

- Mode centrale seule, panneaux Desktop/Mobile natifs selon droits ; suppression centrale avec conservation ou purge des photos.

### Améliorations

- Logo rouge, recherche et mode liste natifs, cartes avec objet parent et compteur masqué en centrale seule.

## 0.4.24

### Améliorations

- Libellés et infobulles des paramètres de connexion estimée clarifiés.

### Correctifs

- Santé affiche les états estimés réels et compteurs distincts ; correction de priorité du statut probable ; avertissements sous champs de formulaire invalides.

## 0.4.23

### Ajouts

- Estimation de fraîcheur configurable par centrale (60/180 min, deux collectes) ; Inconnu après trois échecs API ou deux inventaires sans périphérique ; priorité aux états réels, caméras exclues.

### Améliorations

- Couleurs neutres du widget photo mobile.

## 0.4.22

### Ajouts

- Galerie mobile autonome Safari/iOS Jeedom V2, zoom tactile, navigation et miniatures.

### Améliorations

- Groupes de commandes de visionneuse et confirmation compacte.

## 0.4.21

### Améliorations

- Sauvegarde centrale et commandes enchaînées, réparation et aide dans barre supérieure ; éditeur simplifié.

### Correctifs

- Galerie sans chargement externe bloquant ; suppression sous miniatures, index limité aux photos.

## 0.4.20

### Ajouts

- Zoom local 1–2×, pincement et déplacement ; suppression photo individuelle/caméra/centrale et mise à jour des compteurs ; commandes info actualisées par événements natifs.

### Améliorations

- Journal unique sectoralarm, préfixe CAMERA ; timeout HTTP photo ramené à 55 s.

## 0.4.19

### Ajouts

- Mode sans saisie de PIN par centrale, PIN chiffré côté serveur et effacé à désactivation ; test des actions via pavé PIN.

### Améliorations

- Sauvegarde unifiée du périphérique et commandes ; réautorisation des moyennes et aide en infobulle.

## 0.4.18

### Améliorations

- Configuration avancée native eqLogic.configure et barres d'action en haut des fiches ; inactive avant enregistrement.

## 0.4.17

### Ajouts

- Option de désactivation des moyennes par centrale.

### Correctifs

- Connexion Inconnu sans indicateur explicite, pas de faux online binaire.

## 0.4.16

### Correctifs

- Navigation et retour galerie, remise à zéro du blocage des clics après glissement ; flèches selon position et nombre de photos.

## 0.4.15

### Correctifs

- Index stable, suppression de la capture du pointeur bloquante, image entière et taille adaptative.

## 0.4.14

### Améliorations

- Galerie quasi plein écran, défilement tactile/souris, navigation par glissement et flèches.

## 0.4.13

### Correctifs

- Navigation dans la même modale, identifiant unique par ouverture, dimensions adaptées à l'image.

## 0.4.12

### Ajouts

- Galerie en modale native Jeedom, mosaïque, agrandissement et retour, accès protégé.

## 0.4.11

### Correctifs

- Affectation groupée sans UPDATE inutile, conflits nom/objet ignorés, poursuite du lot et mise à jour limitée aux succès.

## 0.4.10

### Correctifs

- Réassociation des archives après recréation caméra par namespace et série ; restauration des commandes image/date/compteur, contrôles d'unicité, sans déplacer les fichiers.

## 0.4.9

### Ajouts

- File FIFO persistante de cinq demandes par centrale, une capture active, cron minute, déduplication et statut photo.

### Améliorations

- Nettoyage des commandes photo expérimentales obsolètes.

## 0.4.8

### Ajouts

- Prendre une photo avec TakePicture ; miniature et galerie privée sur widget, label et date de réception, dix images par caméra, accès authentifié.

### Améliorations

- Suppression du polling expérimental des crons, anciennes commandes masquées pour compatibilité.

## 0.4.7

### Ajouts

- Déclenchement photographique expérimental TakePicture, délai 100 s, archivage des images exploitables et distinction acceptée sans image ; diagnostic de structure.

## 0.4.6

### Ajouts

- Découverte des détecteurs de fuite d'eau et commande water_leak selon données explicites.

### Améliorations

- Priorité température V2 puis Legacy ; à cette version, zéro des mesures dédiées admis mais zéro GetPanel filtré. Batterie faible explicite et états texte contact/fumée sans inventer de valeurs.

## 0.4.5

### Correctifs

- Diagnostic caméra visible au niveau error ; message si diagnostic Python absent.

## 0.4.4

### Ajouts

- Diagnostic HTTP photo assaini : méthode, chemin, statut, durée, type et taille de réponse, structure JSON et corrélation sûre.

## 0.4.3

### Ajouts

- Mode expérimental d'attente de dernière image demandée sur application mobile : trois essais maximum via cron et action d'annulation, sans déclenchement de prise de vue.

## 0.4.2

### Améliorations

- Erreur photographique contextualisée sans secrets, conservation des archives et statut de diagnostic.

## 0.4.1

### Ajouts

- Récupération manuelle de la dernière image via GetCameraImage, statut/fichier/date/compteur ; rotation dix images, déduplication et verrou d'archive.

## 0.4.0

### Ajouts

- Stockage privé atomique JPEG/PNG, signature et taille 5 Mio, empreinte SHA-256 ; namespace par centrale et série caméra ; contrôle d'appartenance et permissions privées.

