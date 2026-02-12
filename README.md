# Invoice Reminder for [Dolibarr ERP & CRM](https://www.dolibarr.org)

Module Dolibarr pour l'envoi automatique des factures et la relance des impayés.

## Fonctionnalités

### F1 - Envoi automatique des factures validées

- Envoie automatiquement par email les factures dès leur validation
- PDF de la facture en pièce jointe
- Template email Dolibarr configurable
- Anti-doublon : chaque facture n'est envoyée qu'une seule fois
- Résolution intelligente du destinataire : contact de facturation > contact du tiers > email du tiers

### F2 - Relance des factures impayées

- Relance automatique basée sur des paliers configurables
- Chaque palier définit un délai (en jours) et un template email
- Nombre illimité de paliers
- Support des délais négatifs (relance préventive avant échéance)
- Option pour inclure ou exclure les factures partiellement payées
- Anti-doublon par niveau de relance
- Date de référence : date d'échéance (ou date de facturation si absente)

### Fonctionnement

Les deux fonctionnalités sont déclenchées par une **tâche cron** quotidienne configurée automatiquement à l'activation du module.

## Prérequis

- Dolibarr >= 18.0
- Module Factures activé
- Au moins un template email de type "facture_send" configuré (Accueil > Configuration > Emails > Modèles d'emails)

## Installation

### Depuis une archive ZIP

1. Télécharger l'archive du module
2. Dans Dolibarr : Accueil > Configuration > Modules > Déployer un module externe
3. Uploader le fichier ZIP

### Depuis Git

```shell
cd /chemin/vers/dolibarr/htdocs/custom
git clone https://framagit.org/Steph501/dolibarr-mod-invoicereminder.git invoicereminder
```

### Activation

1. Se connecter en tant qu'administrateur
2. Aller dans Configuration > Modules
3. Chercher "Invoice Reminder" et l'activer

## Configuration

Après activation, aller dans **Configuration > Modules > Invoice Reminder > Settings**.

### Envoi automatique (F1)

| Paramètre | Description |
|-----------|-------------|
| Activer l'envoi automatique | Active/désactive F1 |
| Modèle d'email pour l'envoi | Template Dolibarr utilisé pour l'envoi |

### Relance des impayés (F2)

| Paramètre | Description |
|-----------|-------------|
| Activer les relances automatiques | Active/désactive F2 |
| Inclure les factures partiellement payées | Relance aussi les factures avec paiement partiel |

#### Paliers de relance

Ajouter autant de paliers que nécessaire :

| Délai | Template | Effet |
|-------|----------|-------|
| -5 jours | Rappel amical | 5 jours **avant** l'échéance |
| +15 jours | Relance formelle | 15 jours **après** l'échéance |
| +30 jours | Mise en demeure | 30 jours **après** l'échéance |

## Licence

GPLv3 ou (à votre choix) toute version ultérieure. Voir le fichier [COPYING](COPYING).

## Auteur

Stéphane Mallet - <compta@stephane-mallet.com>
