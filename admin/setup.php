<?php
/* Copyright (C) 2004-2017  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		Stéphane Mallet				<compta@stephane-mallet.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    invoicereminder/admin/setup.php
 * \ingroup invoicereminder
 * \brief   InvoiceReminder setup page.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
require_once '../lib/invoicereminder.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Translations
$langs->loadLangs(array("admin", "mails", "invoicereminder@invoicereminder"));

// Initialize a technical object to manage hooks of page. Note that conf->hooks_modules contains an array of hook context
/** @var HookManager $hookmanager */
$hookmanager->initHooks(array('invoiceremindersetup', 'globalsetup'));

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$modulepart = GETPOST('modulepart', 'aZ09');	// Used by actions_setmoduleoptions.inc.php

$value = GETPOST('value', 'alpha');

$error = 0;
$setupnotempty = 0;

// Access control
if (!$user->admin) {
	accessforbidden();
}


/*
 * Actions
 */

// Action : Sauver le template d'envoi
if ($action == 'updatesendtemplate' && !empty($user->admin)) {
	dolibarr_set_const($db, 'INVOICEREMINDER_SEND_TEMPLATE', GETPOSTINT('INVOICEREMINDER_SEND_TEMPLATE'), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
}

// Action : Ajouter un palier de relance
if ($action == 'addlevel' && !empty($user->admin)) {
	$delay_days = GETPOSTINT('delay_days');
	$fk_email_template = GETPOSTINT('fk_email_template');

	if (empty($delay_days) && $delay_days !== 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("InvoiceReminderLevelDelay")), null, 'errors');
	} elseif (empty($fk_email_template)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("InvoiceReminderLevelTemplate")), null, 'errors');
	} else {
		// Calculer la position (max + 1)
		$position = 0;
		$sqlpos = "SELECT MAX(position) as maxpos FROM ".MAIN_DB_PREFIX."invoicereminder_level WHERE entity = ".((int) $conf->entity);
		$respos = $db->query($sqlpos);
		if ($respos) {
			$objpos = $db->fetch_object($respos);
			if ($objpos && $objpos->maxpos !== null) {
				$position = (int) $objpos->maxpos + 1;
			}
		}

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."invoicereminder_level (entity, delay_days, fk_email_template, position, active)";
		$sql .= " VALUES (".((int) $conf->entity).", ".((int) $delay_days).", ".((int) $fk_email_template).", ".((int) $position).", 1)";

		$result = $db->query($sql);
		if ($result) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
}

// Action : Supprimer un palier de relance
if ($action == 'deletelevel' && !empty($user->admin)) {
	$levelid = GETPOSTINT('levelid');
	if (!empty($levelid)) {
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."invoicereminder_level WHERE rowid = ".((int) $levelid)." AND entity = ".((int) $conf->entity);
		$result = $db->query($sql);
		if ($result) {
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		} else {
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
}

$action = 'edit';


/*
 * View
 */

$form = new Form($db);

$help_url = '';
$title = "InvoiceReminderSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-invoicereminder page-admin');

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.$langs->trans("BackToModuleList").'</a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = invoicereminderAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, "invoicereminder@invoicereminder");

// Setup page goes here
echo '<span class="opacitymedium">'.$langs->trans("InvoiceReminderSetupPage").'</span><br><br>';


// Charger les templates email disponibles (utilisé par Bloc 1 et Bloc 2)
$formmail = new FormMail($db);
$formmail->fetchAllEMailTemplate('facture_send', $user, $langs);
$templateList = array();
if (!empty($formmail->lines_model)) {
	foreach ($formmail->lines_model as $tpl) {
		$templateList[$tpl->id] = $tpl->label;
	}
}

// Bloc 1 : Envoi automatique des factures validées
print load_fiche_titre($langs->trans("InvoiceReminderSendTitle"), '', '');
print '<span class="opacitymedium">'.$langs->trans("InvoiceReminderSendDesc").'</span><br><br>';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Parameter").'</td>';
print '<td>'.$langs->trans("Value").'</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$langs->trans("INVOICEREMINDER_SEND_ENABLED").'</td>';
print '<td>'.ajax_constantonoff('INVOICEREMINDER_SEND_ENABLED').'</td>';
print '</tr>';

print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="updatesendtemplate">';
print '<tr class="oddeven">';
print '<td>'.$form->textwithpicto($langs->trans("INVOICEREMINDER_SEND_TEMPLATE"), $langs->trans("InvoiceReminderSendTemplateHelp")).'</td>';
print '<td>';
print $form->selectarray('INVOICEREMINDER_SEND_TEMPLATE', $templateList, getDolGlobalString('INVOICEREMINDER_SEND_TEMPLATE'), 1, 0, 0, '', 0, 0, 0, '', 'minwidth200');
print ' <input type="submit" class="button smallpaddingimp" value="'.$langs->trans("Modify").'">';
print '</td>';
print '</tr>';
print '</form>';

print '</table>';
print '<br>';

// Bloc 2 : Relance des factures impayées
print load_fiche_titre($langs->trans("InvoiceReminderRemindTitle"), '', '');
print '<span class="opacitymedium">'.$langs->trans("InvoiceReminderRemindDesc").'</span><br><br>';

// Charger les paliers existants
$sql = "SELECT rowid, delay_days, fk_email_template, position";
$sql .= " FROM ".MAIN_DB_PREFIX."invoicereminder_level";
$sql .= " WHERE entity = ".((int) $conf->entity);
$sql .= " AND active = 1";
$sql .= " ORDER BY delay_days ASC";
$resql = $db->query($sql);

print '<table class="noborder centpercent">';

// --- Sous-section : Paramètres généraux ---
print '<tr class="liste_titre">';
print '<td colspan="3">'.$langs->trans("InvoiceReminderRemindSettingsSubtitle").'</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$langs->trans("INVOICEREMINDER_REMIND_ENABLED").'</td>';
print '<td colspan="2">'.ajax_constantonoff('INVOICEREMINDER_REMIND_ENABLED').'</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$form->textwithpicto($langs->trans("INVOICEREMINDER_REMIND_PARTIAL"), $langs->trans("InvoiceReminderRemindPartialHelp")).'</td>';
print '<td colspan="2">'.ajax_constantonoff('INVOICEREMINDER_REMIND_PARTIAL').'</td>';
print '</tr>';

// --- Sous-section : Paliers de relance ---
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("InvoiceReminderLevelDelay").'</td>';
print '<td>'.$langs->trans("InvoiceReminderLevelTemplate").'</td>';
print '<td class="right">'.$langs->trans("Action").'</td>';
print '</tr>';

print '<tr class="oddeven"><td colspan="3">'.$form->textwithpicto($langs->trans("InvoiceReminderLevelDelay"), $langs->trans("InvoiceReminderLevelDesc")).'</td></tr>';

// Ligne d'ajout
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="addlevel">';
print '<tr class="oddeven">';
print '<td><input type="number" name="delay_days" class="flat width75" required> '.$langs->trans("days").'</td>';
print '<td>';
print $form->selectarray('fk_email_template', $templateList, '', 1, 0, 0, '', 0, 0, 0, '', 'minwidth200');
print '</td>';
print '<td class="right"><input type="submit" class="button button-add" value="'.dol_escape_htmltag($langs->trans("InvoiceReminderLevelAdd")).'"></td>';
print '</tr>';
print '</form>';

// Lignes existantes
if ($resql) {
	$num = $db->num_rows($resql);
	if ($num == 0) {
		print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("InvoiceReminderLevelNone").'</td></tr>';
	} else {
		while ($obj = $db->fetch_object($resql)) {
			print '<tr class="oddeven">';
			print '<td>'.$obj->delay_days.' '.$langs->trans("days").'</td>';
			print '<td>'.(isset($templateList[$obj->fk_email_template]) ? $templateList[$obj->fk_email_template] : '<span class="error">'.$langs->trans("Deleted").' (ID '.$obj->fk_email_template.')</span>').'</td>';
			print '<td class="right">';
			print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?action=deletelevel&token='.newToken().'&levelid='.$obj->rowid.'" onclick="return confirm(\''.dol_escape_js($langs->trans("InvoiceReminderLevelConfirmDelete")).'\');">';
			print img_picto($langs->trans("Delete"), 'delete');
			print '</a>';
			print '</td>';
			print '</tr>';
		}
	}
}

print '</table>';


// Page end
print dol_get_fiche_end();

llxFooter();
$db->close();
