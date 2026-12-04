# kintai-bundle-rapports-rh

Bundle officiel **rapports RH** de Kintai (slug `rapports-rh`) : le rapport d'**embauche** et le rapport de **démission**,
fusionnés en un seul modèle « rapport sur un employé » (colonne `type` = `embauche` | `demission`), par magasin.

## Fonctionnement

- **Page** `/extensions/rapports-rh` (menu « Rapports RH ») : liste filtrable (magasin, type, année, mois), création,
  fiche, modification, suppression. Seuls les magasins où l'on détient `rapports_rh.view` sont listés.
- **Embauche générée** : à la création d'un employé (événement `Kintai\Contract\Evenements\EmployeCree`, écouté via
  `ecouteurs()`), un rapport d'embauche par appartenance **active** à un magasin non supprimé ; aucun rapport si l'employé
  n'a pas de magasin ; jamais deux rapports d'embauche pour le même couple employé/magasin par ce chemin. Date d'embauche =
  jour courant dans le fuseau du magasin. Le rapport reprend nom, code employé et e-mail de la fiche ; **le reste (furigana,
  sexe, naissance, adresse, téléphones, garant...) est à saisir** : l'événement ne porte que l'identifiant et la table
  `users` du noyau n'a pas ces champs (l'ancien bundle les recopiait).
- **Démission** : saisie par un gérant (date, motif, préavis, responsable, notes). **Le compte de l'employé n'est jamais
  modifié** : le contrat n'a aucun point d'écriture de comptes. La fiche affiche l'état du compte (lecture de `users.actif`)
  et rappelle de le désactiver depuis l'écran des utilisateurs.
- **Bundle désactivé** : plus de menu, de routes ni de génération ; les rapports restent en base.

## Permissions et protection des données

`rapports_rh.view`, `rapports_rh.create`, `rapports_rh.update`, `rapports_rh.delete`. À l'activation, seul le rôle
propriétaire les reçoit : les autres rôles se règlent dans l'écran des rôles.

- Chaque droit s'évalue **dans le magasin du rapport** (rôle global, ou rôle limité à ce magasin ; service `DroitsMagasin`
  du contrat, résolu par le conteneur). Le middleware du noyau ne dit que « détenu quelque part ».
- Un rapport d'un autre magasin, inconnu, ou d'un magasin supprimé répond **404** (aucune fuite sur l'existence) ; lecture
  seule face à une modification ou suppression : **403** ; création sans droit dans le magasin visé : 403.
- `store_id`, `type` et l'auteur ne changent jamais à la modification ; l'employé rattaché doit être membre du magasin du
  rapport ; seuls les champs du type sont écrits.
- Aucune notification. Le seul message de journal (échec de génération) ne contient que des identifiants et le nom de la
  classe d'erreur, jamais un nom, un e-mail, un code employé ni le message d'une exception (une exception SQL embarque ses
  valeurs). Pages de rapport servies avec `Cache-Control: no-store`.
- Une base par organisation (tenancy du noyau) : la table n'existe que là où le bundle est activé.
- Les colonnes (date de naissance, adresse...) sont **en clair** en base.

## Couplage au noyau

Pas d'`App\`. Lecture par requêtes des tables `users` (`nom`, `email`, `code_employe`, `actif`), `stores` (`nom`, `fuseau`,
`deleted_at`), `store_user` (`actif`) : un changement de ce schéma est à
répercuter dans `Rapports` et `GenererEmbauche`. Les droits par magasin passent par `Kintai\Contract\Droits\DroitsMagasin`.
Contrat : `contrat` 1, `contrat_revision` 6.
`EmployeCree` n'est émis que par le formulaire Livewire des utilisateurs : un employé créé par l'API ou l'import n'a pas de
rapport d'embauche.

## Données

Table `rapports_rh_rapports` (migration `rapports_rh_create_tables`), sans clés étrangères (tables du noyau hors du
bundle) ; les horodatages sont en UTC.

## Non porté des anciens bundles `hiring-report` et `resignation-report` (voir le plan 7.4, « Suite »)

- **Désactivation du compte à la date de démission** (tâche cron) et **réactivation** si la date est repoussée : hors contrat
  (pas d'écriture de comptes). À reprendre avec un ajout de contrat.
- Action « Démissionner » sur la ligne d'un employé, section de rapports sur la fiche employé (`sectionsProfil` : filtrage
  par permission globale, fuite possible entre magasins).
- Recopie des champs de la fiche employé absents du noyau (furigana, adresse...).
- Aperçu et téléchargement PDF (mPDF), exports JSON et PDF de la liste, filtre « responsable », API REST.
- Journal d'activité, webhooks, notifications.
- Reprise des données des anciennes tables `hiring_reports` / `resignation_reports`.
- Chiffrement des colonnes sensibles au repos.

## Tests

```
../kintai-app/vendor/bin/phpunit
```

Les tests s'appuient sur `kintai-app` voisin (ou `KINTAI_APP_PATH`) pour le contrat et Illuminate, dans un mini-conteneur
(SQLite en mémoire, tables du noyau reproduites, faux notificateur).

## Analyse statique

PHPStan niveau 6, sans baseline (`phpstan.neon`). Le bundle n'a pas de `vendor` : on utilise le binaire de l'application hôte (larastan inclus). Depuis la racine du bundle :

```
KINTAI_APP_PATH=D:/audri/Xamp/htdocs/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```
