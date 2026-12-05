# Contribuer à Sector Alarm pour Jeedom

## Préparer une modification

- Décrivez le problème, la version du plugin et la version de Jeedom. Pour un problème de sécurité, suivez la [politique de sécurité](SECURITY.md).
- Partez de `develop` et regroupez les changements qui répondent au même problème. Discutez du périmètre avant d’ajouter une fonctionnalité.
- Privilégiez les mécanismes natifs de Jeedom et limitez les changements aux fichiers du plugin. Préservez les identifiants des équipements et des commandes, les scénarios, les historiques, les personnalisations et les photos.
- Pour toute dépendance, ressource ou portion de code tiers ajoutée, indiquez sa source, sa version si elle existe et sa licence.

## Vérifier et soumettre

- Exécutez `git diff --check` et les contrôles de syntaxe des fichiers modifiés.
- Rejouez le parcours concerné avec des données fictives dans un environnement de test autorisé. Les essais se font hors production et sans contact avec une centrale réelle.
- Pour une modification d’interface, vérifiez les parcours Desktop et Mobile concernés en thème clair et sombre.
- Soumettez une pull request vers `develop` avec le résultat attendu, les changements apportés, les contrôles réellement exécutés et les limites connues. Ajoutez uniquement des exemples et captures dépourvus de données privées.

Consultez les [prérequis techniques](docs/prerequis.md) et la [licence du projet](LICENSE).
