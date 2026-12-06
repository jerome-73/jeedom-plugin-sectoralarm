# Changelog Sector Alarm — branche 0.7

## 0.7.0 — Anglais

Cette version établit la base anglaise du plugin en complément du français. Les versions 0.7.x suivantes seront cumulatives : chaque ajout de langue fera avancer le numéro de correctif. L’espagnol a été ajouté en 0.7.1 après validation sur Jeedom TEST.

### Traductions anglaises

- Ajout des traductions `en_US` pour les ressources PHP et JavaScript du plugin, les libellés des vues Panel et Périphérique, les réglages des commandes et les dialogues de confirmation.
- Traduction à l’affichage des libellés et états connus, sans modifier les noms, valeurs ni historiques enregistrés dans Jeedom.
- Traduction des libellés des réglages de périphérique et des actions communes, dont `Name`, `Enable`, `Visible`, `Commands`, `Test`, `Save`, `Delete` et `Cancel`.

### Validation

- Validation manuelle confirmée par l’utilisateur sur Jeedom TEST : les libellés et messages vérifiés apparaissent en anglais lorsque cette langue est sélectionnée.
- Retour à la langue française vérifié par l’utilisateur : les textes réapparaissent en français.
- Cette validation concerne les vues et dialogues exercés sur TEST ; aucun test n’a été exécuté par Codex directement sur les VM.

## 0.7.1 — Espagnol

- Ajout des traductions `es_ES`, couvrant les chaînes présentes dans le dictionnaire anglais 0.7.0 pour les vues Panel et Périphérique, les réglages, commandes, dialogues et galeries.
- Traduction à l’affichage des libellés de commandes d’activation et de désactivation reconnus, sans modifier les noms personnalisés.
- Traduction en anglais et en espagnol du message « Opération échouée : Installation Sector Alarm non liée », dans le journal et la réponse affichée.

### Validation

- Validation visuelle confirmée par l’utilisateur sur Jeedom TEST en espagnol et en anglais.
- Syntaxe PHP, JSON et application/réversion du patch contrôlées.
