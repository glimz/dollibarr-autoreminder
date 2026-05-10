# Invoice Reminder for [Dolibarr ERP & CRM](https://www.dolibarr.org)

Module Dolibarr pour l'envoi automatique des factures et la relance des impayés.

## Fonctionnalités

### F1 - Envoi automatique des factures validées

- Envoie automatiquement par email les factures dès leur validation
- PDF de la facture en pièce jointe
- Template email Dolibarr configurable
- Sélection du template selon la langue par défaut du tiers
- Anti-doublon : chaque facture n'est envoyée qu'une seule fois
- Résolution intelligente du destinataire : contact de facturation > contact du tiers > email du tiers

### F2 - Relance des factures impayées

- Relance automatique basée sur des paliers configurables
- Chaque palier définit un délai (en jours) et un template email
- Sélection du template selon la langue par défaut du tiers
- Nombre illimité de paliers
- Support des délais négatifs (relance préventive avant échéance)
- Option pour inclure ou exclure les factures partiellement payées
- Anti-doublon par niveau de relance
- Date de référence : date d'échéance (ou date de facturation si absente)

### Fonctionnement

Les deux fonctionnalités sont déclenchées par une **tâche cron** quotidienne configurée automatiquement à l'activation du module.


## Installation pas à pas

### Étape 1 : Télécharger le module

Téléchargez le fichier **[module_autoreminder-1.0.0.zip](https://framagit.org/Steph501/dolibarr-mod-autoreminder/-/raw/main/build/module_autoreminder-1.0.0.zip)**.

### Étape 2 : Installer le module dans Dolibarr

1. Connectez-vous à Dolibarr en tant qu'**administrateur**
2. Allez dans **Accueil > Configuration > Modules/Applications**
3. Cliquez sur l'onglet **Déployer/Installer un module externe**
4. Cliquez sur **Choisir un fichier**, sélectionnez le ZIP téléchargé
5. Cliquez sur **Envoyer**

Dolibarr décompresse le module dans le répertoire `custom` automatiquement.

### Étape 3 : Activer le module

1. Restez dans **Accueil > Configuration > Modules/Applications**
2. Dans la section **Modules financiers (Compta/trésorerie)**, repérez **Invoice Reminder**
3. Cliquez sur le bouton **Activer** (interrupteur à droite)

Le module crée automatiquement sa table en base de données et enregistre une tâche cron quotidienne.

### Étape 4 : Préparer vos templates email

Avant de configurer le module, vous devez créer les modèles d'email qui seront utilisés pour l'envoi et les relances.

1. Allez dans **Accueil > Configuration > Emails > Modèles d'emails**
2. Créez un ou plusieurs modèles de type **Envoi facture** (`facture_send`)
3. Rédigez le sujet et le corps du mail pour chaque usage :
   - Un modèle pour l'envoi initial de la facture (F1)
   - Un modèle par niveau de relance souhaité (F2), par exemple :
     - "Rappel amical" (relance préventive)
     - "Relance formelle" (première relance)
     - "Mise en demeure" (dernière relance)
4. Si vous utilisez plusieurs langues :
   - créez une variante par langue avec le même libellé fonctionnel
   - renseignez la langue du modèle dans Dolibarr
   - renseignez la langue par défaut sur le tiers client

Exemple :
- `Friendly reminder` en `en_US`
- `Friendly reminder` en `de_DE`

Le module choisira alors la variante qui correspond à la langue par défaut du tiers, avec repli sur le modèle configuré si aucune variante n'existe.

> **Astuce** : dans le corps du mail, vous pouvez utiliser les variables de substitution Dolibarr (`__REF__`, `__AMOUNT__`, `__CUSTOMER_NAME__`, etc.).

### Étape 5 : Configurer le module

1. Allez dans **Accueil > Configuration > Modules/Applications**
2. Sur la ligne **Invoice Reminder**, cliquez sur l'icône **⚙ Configurer**

#### Envoi automatique (F1)

| Paramètre | Description |
|-----------|-------------|
| Activer l'envoi automatique | Active/désactive l'envoi des factures à la validation |
| Modèle d'email pour l'envoi | Sélectionnez le template créé à l'étape 4 |

#### Relance des impayés (F2)

| Paramètre | Description |
|-----------|-------------|
| Activer les relances automatiques | Active/désactive les relances |
| Inclure les factures partiellement payées | Si activé, relance aussi les factures avec un paiement partiel |

Puis ajoutez vos **paliers de relance** dans le tableau en bas :

- Indiquez le **délai en jours** par rapport à la date d'échéance
- Sélectionnez le **template email** correspondant
- Cliquez sur **Ajouter un palier**

**Exemples de paliers :**

| Délai | Template | Effet |
|-------|----------|-------|
| -5 jours | Rappel amical | Envoyé 5 jours **avant** l'échéance |
| +15 jours | Relance formelle | Envoyé 15 jours **après** l'échéance |
| +30 jours | Mise en demeure | Envoyé 30 jours **après** l'échéance |

### C'est prêt !

Le module fonctionne de manière autonome via la tâche cron. À chaque exécution :

- **F1** envoie les factures validées qui n'ont pas encore été envoyées
- **F2** envoie les relances pour les factures impayées dont le délai est atteint

Chaque envoi est tracé dans l'agenda de la facture pour éviter les doublons.

> **Vérification** : pour vérifier que le cron fonctionne, allez dans **Accueil > Configuration > Tâches planifiées** et vérifiez que la tâche **AutoReminder** est active avec une date de prochaine exécution.

> **Fréquence** : par défaut, la tâche s'exécute une fois par jour. Vous pouvez modifier cette fréquence dans **Accueil > Configuration > Tâches planifiées** en cliquant sur la tâche AutoReminder.


## Installation pour développeurs

```shell
cd /chemin/vers/dolibarr/htdocs/custom
git clone https://framagit.org/Steph501/dolibarr-mod-autoreminder.git autoreminder
```

Puis activer le module dans l'interface (étape 3).


## Prérequis

- Dolibarr >= 18.0
- Module Factures activé
- Au moins un template email de type "Envoi facture" configuré


## Licence

GPLv3 ou (à votre choix) toute version ultérieure. Voir le fichier [COPYING](COPYING).

## Auteur

Stéphane Mallet - <contact@stephane-mallet.fr>
