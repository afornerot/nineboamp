# Ce que l'IA reçoit, analyse par analyse

Ce document recense ce qui est transmis à l'IA pour chacune des trois analyses
d'un marché (note, chat, rapport), d'où vient chaque donnée et où elle est
coupée. Il sert à deux choses :

- savoir quel contenu retoucher pour améliorer une analyse ;
- tenir à jour la page d'aide `/user/aide` (« Comprendre l'IA » dans le menu),
  qui présente les mêmes informations aux utilisateurs, sans vocabulaire
  technique.

Le fonctionnement interne de l'agent et des prompts est décrit dans
[ai.md](ai.md), la détection dans [boamp.md](boamp.md), l'indexation des pièces
dans [amoxtli.md](amoxtli.md).

## Vue d'ensemble

| Étape | Déclenchement | Recherche dans les pièces | Sortie |
|---|---|---|---|
| Détection | Cron quotidien `app:boamp:search` | Non | Liste d'avis candidats |
| Note (scoring) | À la suite de la détection, ou bouton « Requalifier » | Non | Note sur 100, priorité, explication, note par produit |
| Chat | Question posée sur la fiche du marché | Oui | Réponse |
| Rapport | Bouton de l'onglet « Rapports » | Oui | Rapport en dix sections, verdict |

Trois sources alimentent ces étapes :

| Source | Qui l'écrit | Écran |
|---|---|---|
| Catalogue produits (nom, description courte, mots-clés, secteurs, fiche) | Les utilisateurs | `/user/product` |
| Compétences de l'entreprise (présentation, savoir-faire, offre, exclusions) | Les utilisateurs | `/user/competence` |
| Annonce BOAMP et pièces déposées sur le marché | L'acheteur ; les pièces sont déposées par les utilisateurs | Fiche du marché |

## Détection

Aucune IA n'intervient dans la recherche elle-même.

| Donnée utilisée | Limite | Code |
|---|---|---|
| Mots-clés de tous les produits, dédoublonnés sans tenir compte de la casse | 50 mots-clés (`MAX_KEYWORDS`) | `BoampFinderService::collectKeywords()` |
| Date limite de réponse de l'avis | Au moins 30 jours (`MIN_DAYS_DEADLINE`) | `BoampFinderService::filterCandidates()` |
| Avis lus par passage | 1 000 (`MAX_RESULTS`) | `BoampFinderService::fetchResults()` |
| Avis notés par passage | 30 (`MAX_DETAILS`) | `BoampFinderService::run()` |

À retenir :

- Les mots-clés sont cherchés dans l'objet de l'avis et ses descripteurs, par
  mots entiers. Un marché qui n'en contient aucun n'est jamais vu.
- Quand le champ « Mots-clés » d'un produit est vide, l'IA les déduit de la
  fiche (12 000 premiers caractères), jusqu'à 10 mots-clés et 5 secteurs
  (`ProductMetadataExtractor`). Elle ne remplace jamais un champ déjà rempli.
- Les secteurs ne participent pas à la recherche : ils ne servent qu'à la note.
- Un marché déjà noté est écarté avant de remplir les 30 places : il n'est
  renoté que par le bouton « Requalifier ».

## Note (scoring)

Un seul appel à l'IA, sans outil : elle ne peut rien aller chercher.

| Donnée transmise | Source | Limite | Code |
|---|---|---|---|
| Compétences actives, par catégorie | Compétences | Aucune (500 caractères par ligne à la saisie) | `CompanyContextBuilder::build()` |
| Identifiant, titre, acheteur, montant, date limite | Annonce | — | `BoampFinderService::scoreAndQualify()` |
| Description de l'annonce | Annonce | 2 000 caractères | `buildScoreUserPrompt()`, `agent-go/internal/flow/score.go` |
| Par produit : nom, identifiant | Catalogue | — | `formatProducts()`, `agent-go/internal/flow/flow.go` |
| Par produit : description courte | Catalogue | **300 caractères** | idem |
| Par produit : mots-clés, secteurs | Catalogue | Aucune | idem |

Ne sont pas transmis : la fiche produit, les pièces du marché, le chat, le
commentaire et le statut du marché.

Ce que l'IA rend, et les bornes appliquées à sa réponse (`score.go`) :

| Champ | Borne |
|---|---|
| Note globale sur 100 et priorité (A ≥ 80, B ≥ 60, C sinon) | — |
| Explication | 400 caractères, coupée en fin de phrase |
| Par produit : note, priorité, pertinence | 300 caractères pour la pertinence |
| Par produit : cinq sous-notes | fonctionnel /40, métier /20, technique /20, commercial /10, complexité /10 |

La note globale est celle que l'IA renvoie : la consigne de `scoring.user.md`
lui demande de reprendre la meilleure note produit, avec un bonus si plusieurs
produits atteignent 50, plafonnée à 100. Aucune formule n'est appliquée ensuite
côté application. La note peut donc varier de quelques points d'un passage à
l'autre sur le même marché.

Conséquence pratique : la description courte d'un produit doit dire l'essentiel
dans ses 300 premiers caractères. C'est la longueur que produisent le bouton
« Générer avec l'IA » et l'extraction automatique ; le formulaire en accepte
davantage, mais la suite n'est lue ni par la note ni par le rapport.

## Chat

L'agent dispose d'outils et peut enchaîner jusqu'à 10 allers-retours par
question (`MaxIterations`).

Transmis d'office :

| Donnée | Source | Limite | Code |
|---|---|---|---|
| Compétences actives | Compétences | — | `CompanyContextBuilder::build()` |
| Titre, acheteur, montant, date limite, note, lien | Marché | — | `MarketChatController::formatMarketInfoForAgent()` |
| Description de l'annonce | Annonce | 1 000 caractères | idem |
| Produits associés avec leur pertinence | Résultat de la note | 3 produits, 200 caractères de pertinence | idem |
| Historique de la conversation | Chat | 10 derniers messages | `MarketChatController::buildHistoryForAgent()` |

Consultable par l'IA à la demande (`agent-go/internal/tools/tools.go`) :

| Outil | Ce qu'il renvoie | Limite |
|---|---|---|
| `amoxtli_search` | Passages des pièces indexées du marché | 5 résultats par défaut, 4 000 caractères par passage, 40 000 par recherche |
| `list_documents` | Liste des pièces indexées | — |
| `search_products` | Produits dont le nom correspond : identifiant, nom, description | 200 caractères de description |
| `get_product_info` | Un produit complet : description, mots-clés, secteurs, fiche | Aucune |

Une pièce n'existe pour l'IA qu'une fois déposée sur la fiche du marché et
indexée (onglet des documents indexés). Si l'agent est injoignable, le chat se
replie sur un appel direct depuis PHP, avec une recherche préalable dans les
pièces et sans accès aux fiches produits.

## Rapport

Même mécanisme d'outils que le chat, avec un plan imposé en dix sections
(`report.system.md`).

Transmis d'office :

| Donnée | Source | Limite | Code |
|---|---|---|---|
| Compétences actives | Compétences | — | `CompanyContextBuilder::build()` |
| Titre, acheteur, montant, date limite, date du jour | Marché | — | `buildReportUserPrompt()`, `agent-go/internal/flow/report.go` |
| Description de l'annonce | Annonce | 4 000 caractères | idem |
| Produits associés au marché : nom, description, mots-clés, secteurs | Résultat de la note, catalogue | 300 caractères de description | `MarketReportService::buildPayload()` |
| Catalogue complet : nom, identifiant, description courte | Catalogue | 300 caractères par produit | `MarketReportService::buildCatalogueString()` |
| Messages du chat marqués d'une étoile | Chat | 50 derniers, 1 000 caractères chacun | `findImportantForMarket()`, `report.go` |

Les outils sont ceux du chat. La consigne demande à l'IA de chercher dans le
règlement de consultation, le CCAP et le CCTP les contraintes imposées
(section 03) et les dates (section 08).

À retenir :

- Un message de chat est étoilé par défaut (`MarketChatMessage::$important`) :
  tout l'échange part dans le rapport tant qu'on n'a pas retiré d'étoile.
- Sans pièces déposées, le rapport s'en tient à l'annonce et écrit
  « Non communiqué » : la consigne interdit d'inventer une information.
- Le commentaire et le statut du marché ne sont pas transmis.

## Quel contenu agit sur quoi

| Contenu | Détection | Note | Chat | Rapport |
|---|:---:|:---:|:---:|:---:|
| Mots-clés du produit | oui | oui | à la demande | oui |
| Description courte | — | 300 car. | à la demande | 300 car. |
| Secteurs cibles | — | oui | à la demande | oui |
| Fiche produit | mots-clés déduits si le champ est vide | — | à la demande | à la demande |
| Compétences et exclusions | — | oui | oui | oui |
| Pièces du marché | — | — | à la demande | à la demande |
| Messages étoilés du chat | — | — | 10 derniers messages, étoilés ou non | oui |

Une modification de contenu vaut pour les analyses suivantes. Elle ne change
pas les notes déjà enregistrées : il faut requalifier le marché.

## La page d'aide

| Élément | Fichier |
|---|---|
| Route `/user/aide` (`app_help`) | `src/Controller/HelpController.php` |
| Gabarit, styles et script du film | `templates/help/analyse.html.twig` |
| Diagnostic des contenus | `src/Service/ContentDiagnostic.php` |
| Test du diagnostic | `tests/Service/ContentDiagnosticTest.php` |

La page tient dans un seul gabarit, sans bibliothèque ajoutée.

- **Le film** : cinq scènes superposées dans une grille ; la scène active porte
  la classe `is-active`, qui déclenche ses animations CSS. Le défilement suit
  l'animation de la barre de progression (fin d'animation = scène suivante),
  ce qui donne la pause sans minuterie. La durée d'une scène se règle par
  `--scene-time` sur `#aide-film`. Le film s'arrête hors de l'écran, et ne
  défile pas tout seul si le navigateur demande de réduire les animations.
- **Les mots-clés de la première scène** sont ceux du catalogue, avec une
  liste d'exemples si le catalogue en compte moins de quatre.
- **Les textes** (ce que l'IA reçoit, les réglages, les questions) sont des
  tableaux Twig en tête de gabarit.
- **Le diagnostic** est recalculé à chaque affichage. `ContentDiagnostic`
  contrôle : description courte présente, description courte de 300 caractères
  au plus, mots-clés présents, fiche présente, présentation de l'entreprise,
  au moins une exclusion.

### Compteurs de caractères dans les formulaires

Les champs dont la longueur compte affichent un compteur non bloquant, avec la
raison de la limite : description courte (300, note), secteurs (255, taille de
la colonne), fiche (12 000, extraction des mots-clés), consigne pour l'IA
(2 000) et libellé d'une compétence (500, validation).

Le compteur vient de `templates/include/char_counter.html.twig`, inclus dans le
bloc `localscript` du formulaire. Il suit tout champ portant les attributs
`data-counter-limit` et `data-counter-reason`, posés dans `ProductType` et
`CompetenceType` à partir des constantes du code. Il ne bloque jamais la
saisie ni l'enregistrement.

### Tenir la page à jour

Les limites affichées sont écrites en dur dans le gabarit, car elles vivent
dans des constantes PHP et Go sans source commune. Après un changement de l'une
d'elles, corriger dans le même commit ce document, le gabarit et, pour la
description courte, `ContentDiagnostic::SCORING_DESCRIPTION_LIMIT`.

| Valeur affichée | Où elle est définie |
|---|---|
| 50 mots-clés, 30 jours, 30 marchés par passage | Constantes de `BoampFinderService` |
| 2 000 caractères d'annonce (note) | `buildScoreUserPrompt()`, `score.go` |
| 300 caractères de description courte (note et rapport) | `maxProductDescriptionRunes`, `flow.go` ; `MarketReportService` |
| 1 000 caractères d'annonce, 3 produits, 10 messages (chat) | `MarketChatController` |
| 10 allers-retours | `MaxIterations`, configuration de l'agent |
| 4 000 caractères d'annonce, 1 000 par message (rapport) | `buildReportUserPrompt()`, `report.go` |
| 50 messages étoilés | `MarketReportService::buildPayload()` |
| Barème 40/20/20/10/10, seuils A/B/C | `scoring.user.md` |
| Titres des dix sections | `report.system.md` |
