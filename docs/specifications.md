# InvoiceReminder - Specifications MVP

## F1 - Envoi automatique des factures validees

- **Declencheur** : cron quotidien
- **Cible** : factures statut "validee" (1) pas encore envoyees
- **Destinataire** (par priorite) :
  1. Contact de facturation du tiers
  2. Contact du tiers
  3. Email du tiers (fallback)
- **Contenu** : template email Dolibarr selectionne dans le setup + PDF joint
- **Tracabilite** : agendaevent pour ne pas renvoyer

## F2 - Relance des factures impayees

- **Declencheur** : cron quotidien
- **Cible** : factures impayees dont le delai est depasse
- **Date de reference** : date d'echeance si elle existe, sinon date de facturation
- **Niveaux** : table `dlbrr_invoicereminder_level`
  - 1 palier = 1 delai (jours) + 1 template email Dolibarr
  - Nombre illimite de paliers configurables
  - Pas de palier par defaut : si table vide, pas de relance
- **Destinataire** : meme logique de priorite que F1
- **Contenu** : template email specifique au palier + PDF joint
- **Tracabilite** : agendaevent par niveau de relance (code = AC_INVOICEREMINDER_REMIND_N)
- **Option** : inclure ou non les factures partiellement payees

## Setup du module

- Selecteur de template email Dolibarr pour l'envoi (F1)
- CRUD des paliers de relance (F2) : tableau avec delai + selecteur template + actions ajouter/supprimer
