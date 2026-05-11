<?php
/* Copyright (C) 2026		Stéphane Mallet		<contact@stephane-mallet.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/autoreminder.class.php
 * \ingroup autoreminder
 * \brief   Business class for AutoReminder module
 */

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';

/**
 * Class AutoReminder
 */
class AutoReminder
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string Error message
	 */
	public $error = '';

	/**
	 * @var string Output message for cron
	 */
	public $output = '';

	/**
	 * Action code for invoice sending tracking
	 */
	const ACTION_SEND = 'AC_AUTOREMINDER_SEND';

	/**
	 * Action code prefix for reminder tracking (suffixed with level rowid)
	 */
	const ACTION_REMIND_PREFIX = 'AC_AUTOREMINDER_REMIND_';

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Cron entry point. Called by Dolibarr scheduled job system.
	 *
	 * @return int 0 if OK, <>0 if KO
	 */
	public function doScheduledJob()
	{
		global $conf, $langs, $user;

		$error = 0;
		$this->output = '';
		$this->error = '';

		dol_syslog(__METHOD__." start", LOG_INFO);

		// F1 : Envoi automatique des factures validées
		if (getDolGlobalString('AUTOREMINDER_SEND_ENABLED')) {
			$result = $this->sendValidatedInvoices();
			if ($result < 0) {
				$error++;
			}
		}

		// F2 : Relance des factures impayées
		if (getDolGlobalString('AUTOREMINDER_REMIND_ENABLED')) {
			$result = $this->sendReminders();
			if ($result < 0) {
				$error++;
			}
		}

		dol_syslog(__METHOD__." end", LOG_INFO);

		return $error;
	}

	/**
	 * F1 : Send validated invoices that have not been sent yet.
	 *
	 * @return int Number of invoices sent, or -1 if error
	 */
	public function sendValidatedInvoices()
	{
		global $conf, $langs, $user;

		$langs->load('bills');

		$templateId = getDolGlobalString('AUTOREMINDER_SEND_TEMPLATE');
		if (empty($templateId)) {
			$this->output .= "F1: No email template configured for sending.\n";
			dol_syslog(__METHOD__." No email template configured", LOG_WARNING);
			return 0;
		}

		// Chercher les factures validées (statut 1)
		$sql = "SELECT f.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."facture as f";
		$sql .= " WHERE f.fk_statut = ".Facture::STATUS_VALIDATED;
		$sql .= " AND f.entity IN (".getEntity('invoice').")";
		$sql .= " ORDER BY f.datef ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__." SQL error: ".$this->error, LOG_ERR);
			return -1;
		}

		$sent = 0;
		$num = $this->db->num_rows($resql);
		$this->output .= "F1: ".$num." validated invoice(s) found.\n";

		while ($obj = $this->db->fetch_object($resql)) {
			// Charger la facture
			$facture = new Facture($this->db);
			$facture->fetch($obj->rowid);

			// Vérifier si déjà envoyée
			if ($this->hasBeenSent($facture->id, self::ACTION_SEND)) {
				continue;
			}

			// Trouver le destinataire
			$recipient = $this->getRecipientEmail($facture->socid);
			if (empty($recipient['email'])) {
				$this->output .= "F1: Invoice ".$facture->ref." skipped - no email found for thirdparty.\n";
				dol_syslog(__METHOD__." No email for invoice ".$facture->ref, LOG_WARNING);
				continue;
			}

			// Récupérer le PDF
			$pdfPath = $this->getInvoicePdfPath($facture);
			if (empty($pdfPath)) {
				$this->output .= "F1: Invoice ".$facture->ref." skipped - no PDF found.\n";
				dol_syslog(__METHOD__." No PDF for invoice ".$facture->ref, LOG_WARNING);
				continue;
			}

			// Charger le template email
			$emailContent = $this->getEmailFromTemplate($templateId, $facture, $recipient);
			if (empty($emailContent)) {
				$this->output .= "F1: Invoice ".$facture->ref." skipped - email template error.\n";
				continue;
			}

			// Envoyer l'email
			$from = getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
			$mail = new CMailFile(
				$emailContent['subject'],
				$recipient['email'],
				$from,
				$emailContent['body'],
				array($pdfPath),						// fichiers joints
				array('application/pdf'),				// mimetypes
				array(basename($pdfPath)),				// filenames
				'', '', 0, 1							// msgishtml = 1
			);

			if ($mail->sendfile()) {
				// Tracer l'envoi dans l'agenda
				$this->logAction(
					$facture,
					self::ACTION_SEND,
					$recipient['email'],
					$from,
					$emailContent['subject'],
					$emailContent['body']
				);
				$sent++;
				$this->output .= "F1: Invoice ".$facture->ref." sent to ".$recipient['email'].".\n";
				dol_syslog(__METHOD__." Invoice ".$facture->ref." sent to ".$recipient['email'], LOG_INFO);
			} else {
				$this->output .= "F1: Invoice ".$facture->ref." send FAILED: ".$mail->error."\n";
				dol_syslog(__METHOD__." Send failed for ".$facture->ref.": ".$mail->error, LOG_ERR);
			}
		}

		$this->output .= "F1: ".$sent." invoice(s) sent.\n";
		return $sent;
	}

	/**
	 * Check if an action with given code already exists for this invoice.
	 *
	 * @param int    $invoiceId Invoice ID
	 * @param string $actionCode Action code to check
	 * @return bool True if already sent
	 */
	private function hasBeenSent($invoiceId, $actionCode)
	{
		$sql = "SELECT COUNT(*) as nb";
		$sql .= " FROM ".MAIN_DB_PREFIX."actioncomm";
		$sql .= " WHERE fk_element = ".((int) $invoiceId);
		$sql .= " AND elementtype = 'invoice'";
		$sql .= " AND code = '".$this->db->escape($actionCode)."'";

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			return ($obj->nb > 0);
		}
		return false;
	}

	/**
	 * Get the best recipient email for a thirdparty.
	 * Priority: billing contact > any contact > thirdparty email
	 *
	 * @param int $socid Thirdparty ID
	 * @return array ['email' => string, 'name' => string]
	 */
	private function getRecipientEmail($socid)
	{
		// 1. Chercher un contact de facturation
		$sql = "SELECT sp.email, sp.firstname, sp.lastname";
		$sql .= " FROM ".MAIN_DB_PREFIX."socpeople as sp";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."element_contact as ec ON ec.fk_socpeople = sp.rowid";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."c_type_contact as tc ON tc.rowid = ec.fk_c_type_contact";
		$sql .= " WHERE sp.fk_soc = ".((int) $socid);
		$sql .= " AND tc.code = 'BILLING'";
		$sql .= " AND tc.element = 'facture'";
		$sql .= " AND sp.email IS NOT NULL AND sp.email != ''";
		$sql .= " LIMIT 1";

		$resql = $this->db->query($sql);
		if ($resql && $this->db->num_rows($resql) > 0) {
			$obj = $this->db->fetch_object($resql);
			return array(
				'email' => $obj->email,
				'name' => trim($obj->firstname.' '.$obj->lastname)
			);
		}

		// 2. Chercher n'importe quel contact avec un email
		$sql = "SELECT sp.email, sp.firstname, sp.lastname";
		$sql .= " FROM ".MAIN_DB_PREFIX."socpeople as sp";
		$sql .= " WHERE sp.fk_soc = ".((int) $socid);
		$sql .= " AND sp.email IS NOT NULL AND sp.email != ''";
		$sql .= " LIMIT 1";

		$resql = $this->db->query($sql);
		if ($resql && $this->db->num_rows($resql) > 0) {
			$obj = $this->db->fetch_object($resql);
			return array(
				'email' => $obj->email,
				'name' => trim($obj->firstname.' '.$obj->lastname)
			);
		}

		// 3. Fallback : email du tiers
		$societe = new Societe($this->db);
		$societe->fetch($socid);
		return array(
			'email' => $societe->email,
			'name' => $societe->name
		);
	}

	/**
	 * Get the PDF path for an invoice.
	 *
	 * @param Facture $facture Invoice object
	 * @return string|null Full path to PDF or null if not found
	 */
	private function getInvoicePdfPath($facture)
	{
		global $conf;

		$ref = dol_sanitizeFileName($facture->ref);
		$file = $conf->facture->dir_output.'/'.$ref.'/'.$ref.'.pdf';

		if (file_exists($file)) {
			return $file;
		}

		dol_syslog(__METHOD__." PDF not found at ".$file, LOG_WARNING);
		return null;
	}

	/**
	 * Load an email template and substitute variables.
	 *
	 * @param int     $templateId Template ID
	 * @param Facture $facture    Invoice object
	 * @param array   $recipient  Recipient info ['email', 'name']
	 * @return array|null ['subject' => string, 'body' => string] or null on error
	 */
	private function getEmailFromTemplate($templateId, $facture, $recipient)
	{
		global $conf, $langs, $user;

		// Load thirdparty first so we can reuse its default language for template lookup.
		$facture->fetch_thirdparty();

		$outputlangs = $langs;
		if (getDolGlobalInt('MAIN_MULTILANGS') && !empty($facture->thirdparty->default_lang)) {
			$outputlangs = new Translate('', $conf);
			$outputlangs->setDefaultLang($facture->thirdparty->default_lang);
			$outputlangs->loadLangs(array('main', 'bills', 'mails'));
		}

		$formmail = new FormMail($this->db);
		$basemessage = $formmail->getEMailTemplate(
			$this->db,
			'facture_send',
			$user,
			$langs,
			(int) $templateId
		);

		if (empty($basemessage) || empty($basemessage->content)) {
			dol_syslog(__METHOD__." Template ".$templateId." not found or empty", LOG_ERR);
			return null;
		}

		$arraymessage = $basemessage;

		// When translated variants share the same label, prefer the recipient language.
		if (!empty($basemessage->label) && is_object($outputlangs) && !empty($outputlangs->defaultlang)) {
			$localizedmessage = $formmail->getEMailTemplate(
				$this->db,
				'facture_send',
				$user,
				$outputlangs,
				0,
				1,
				$basemessage->label
			);

			if (!empty($localizedmessage) && !empty($localizedmessage->content)) {
				$arraymessage = $localizedmessage;
			}
		}

		$subject = $arraymessage->topic;
		$body = $arraymessage->content;

		// Use the recipient language for substitutions as well.
		$substitutionarray = getCommonSubstitutionArray($outputlangs, 0, null, $facture);
		$substitutionarray['__CONTACTCIVNAME__'] = $recipient['name'];
		complete_substitutions_array($substitutionarray, $outputlangs, $facture);

		$subject = make_substitutions($subject, $substitutionarray);
		$body = make_substitutions($body, $substitutionarray);

		return array('subject' => $subject, 'body' => $body);
	}

	/**
	 * F2 : Send reminders for unpaid invoices based on configured levels.
	 *
	 * @return int Number of reminders sent, or -1 if error
	 */
	public function sendReminders()
	{
		global $conf, $langs, $user;

		$langs->load('bills');

		// 1. Charger les paliers
		$levels = $this->getReminderLevels();
		if (empty($levels)) {
			$this->output .= "F2: No reminder levels configured.\n";
			dol_syslog(__METHOD__." No reminder levels configured", LOG_WARNING);
			return 0;
		}

		// 2. Requete factures impayees
		$sql = "SELECT DISTINCT f.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."facture as f";
		if (!getDolGlobalString('AUTOREMINDER_REMIND_PARTIAL')) {
			$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."paiement_facture as pf ON pf.fk_facture = f.rowid";
		}
		$sql .= " WHERE f.fk_statut = ".Facture::STATUS_VALIDATED;
		$sql .= " AND f.paye = 0";
		$sql .= " AND f.entity IN (".getEntity('invoice').")";
		if (!getDolGlobalString('AUTOREMINDER_REMIND_PARTIAL')) {
			$sql .= " GROUP BY f.rowid";
			$sql .= " HAVING SUM(pf.amount) IS NULL OR SUM(pf.amount) = 0";
		}
		$sql .= " ORDER BY f.date_lim_reglement ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__." SQL error: ".$this->error, LOG_ERR);
			return -1;
		}

		$sent = 0;
		$num = $this->db->num_rows($resql);
		$this->output .= "F2: ".$num." unpaid invoice(s) found.\n";

		while ($obj = $this->db->fetch_object($resql)) {
			$facture = new Facture($this->db);
			$facture->fetch($obj->rowid);

			// Date de reference : date limite de reglement, sinon date de facture
			$dateRef = !empty($facture->date_lim_reglement) ? $facture->date_lim_reglement : $facture->date;
			$joursDepasses = (int) round((dol_now() - $dateRef) / 86400);

			// Parcourir les paliers (ordre croissant delay_days)
			$levelCount = count($levels);
			foreach ($levels as $index => $level) {
				$nextDelayDays = ($index + 1 < $levelCount) ? (int) $levels[$index + 1]->delay_days : null;
				if (!$this->isReminderLevelDue((int) $level->delay_days, $nextDelayDays, $joursDepasses)) {
					continue;
				}

				$actionCode = self::ACTION_REMIND_PREFIX.$level->rowid;

				if ($this->hasBeenSent($facture->id, $actionCode)) {
					continue;
				}

				// Ce palier doit etre envoye
				$recipient = $this->getRecipientEmail($facture->socid);
				if (empty($recipient['email'])) {
					$this->output .= "F2: Invoice ".$facture->ref." skipped - no email found for thirdparty.\n";
					dol_syslog(__METHOD__." No email for invoice ".$facture->ref, LOG_WARNING);
					break;
				}

				$pdfPath = $this->getInvoicePdfPath($facture);
				if (empty($pdfPath)) {
					$this->output .= "F2: Invoice ".$facture->ref." skipped - no PDF found.\n";
					dol_syslog(__METHOD__." No PDF for invoice ".$facture->ref, LOG_WARNING);
					break;
				}

				$emailContent = $this->getEmailFromTemplate($level->fk_email_template, $facture, $recipient);
				if (empty($emailContent)) {
					$this->output .= "F2: Invoice ".$facture->ref." skipped - email template error (template ID ".$level->fk_email_template.").\n";
					break;
				}

				$from = getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
				$mail = new CMailFile(
					$emailContent['subject'],
					$recipient['email'],
					$from,
					$emailContent['body'],
					array($pdfPath),
					array('application/pdf'),
					array(basename($pdfPath)),
					'', '', 0, 1
				);

				if ($mail->sendfile()) {
					$this->logAction(
						$facture,
						$actionCode,
						$recipient['email'],
						$from,
						$emailContent['subject'],
						$emailContent['body']
					);
					$sent++;
					$this->output .= "F2: Invoice ".$facture->ref." reminder level ".$level->delay_days."d sent to ".$recipient['email'].".\n";
					dol_syslog(__METHOD__." Invoice ".$facture->ref." reminder level ".$level->delay_days."d sent to ".$recipient['email'], LOG_INFO);
				} else {
					$this->output .= "F2: Invoice ".$facture->ref." send FAILED: ".$mail->error."\n";
					dol_syslog(__METHOD__." Send failed for ".$facture->ref.": ".$mail->error, LOG_ERR);
				}

				// 1 seul envoi par facture par run
				break;
			}
		}

		$this->output .= "F2: ".$sent." reminder(s) sent.\n";
		return $sent;
	}

	/**
	 * Check if a reminder level matches the current due-date offset.
	 *
	 * @param int      $delayDays     Reminder offset in days relative to due date
	 * @param int|null $nextDelayDays Next configured reminder offset, if any
	 * @param int      $daysFromDue   Signed number of days from the due date
	 * @return bool True if this level should be sent now
	 */
	private function isReminderLevelDue($delayDays, $nextDelayDays, $daysFromDue)
	{
		if ($daysFromDue < $delayDays) {
			return false;
		}

		// Preventive reminders must stay before the due date.
		if ($delayDays < 0) {
			if ($daysFromDue >= 0) {
				return false;
			}

			if ($nextDelayDays !== null) {
				$upperBound = min($nextDelayDays, 0);
				if ($daysFromDue >= $upperBound) {
					return false;
				}
			}

			return true;
		}

		if ($nextDelayDays !== null && $daysFromDue >= $nextDelayDays) {
			return false;
		}

		return true;
	}

	/**
	 * Get configured reminder levels for current entity.
	 *
	 * @return array Array of objects {rowid, delay_days, fk_email_template}
	 */
	private function getReminderLevels()
	{
		global $conf;

		$sql = "SELECT rowid, delay_days, fk_email_template";
		$sql .= " FROM ".MAIN_DB_PREFIX."autoreminder_level";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND active = 1";
		$sql .= " ORDER BY delay_days ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__." SQL error: ".$this->db->lasterror(), LOG_ERR);
			return array();
		}

		$levels = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$levels[] = $obj;
		}
		return $levels;
	}

	/**
	 * Log an action in Dolibarr agenda.
	 *
	 * @param Facture $facture    Invoice object
	 * @param string  $actionCode Action code
	 * @param string  $emailTo    Recipient email
	 * @param string  $emailFrom  Sender email
	 * @param string  $subject    Email subject
	 * @param string  $body       Email body
	 * @return int Action ID or -1 on error
	 */
	private function logAction($facture, $actionCode, $emailTo, $emailFrom, $subject, $body)
	{
		global $user;

		$action = new ActionComm($this->db);
		$action->type_code = 'AC_OTH_AUTO';
		$action->code = $actionCode;
		$action->label = 'AutoReminder: '.$facture->ref;
		$action->note_private = dol_string_nohtmltag($body);
		$action->fk_element = $facture->id;
		$action->elementtype = 'invoice';
		$action->socid = $facture->socid;
		$action->datep = dol_now();
		$action->datef = dol_now();
		$action->percentage = -1; // Not applicable
		$action->userownerid = $user->id;
		$action->email_to = $emailTo;
		$action->email_from = $emailFrom;
		$action->email_subject = $subject;

		$result = $action->create($user);
		if ($result < 0) {
			dol_syslog(__METHOD__." Action create error: ".$action->error, LOG_ERR);
		}
		return $result;
	}
}
