# Changelog Sector Alarm — branche 0.5

## 0.5.0

### Correctifs

- Validation commune de l’association entre caméra et archive pour la lecture, le téléchargement, l’export et la suppression de photos.
- Lecture des paramètres des suppressions, des purges et des actions PIN dans le corps des requêtes POST.
- Limitation des changements de permissions et de la création des règles Apache au dossier de données du plugin.
- Remplacement des détails d’exceptions techniques Python par un message fixe et filtrage des valeurs journalisées dans les diagnostics caméra.
- Arrêt du traitement dès épuisement du budget caméra et classement du résultat en délai dépassé.
- Limitation à 2 Kio et validation des réponses du worker photo. Le motif d’annulation après une capture ignorée est transmis séparément du texte affiché.
