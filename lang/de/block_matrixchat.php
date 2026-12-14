<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German language strings for block_matrixchat.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Kurschat (Matrix)';
$string['privacy:metadata:cache:usertokens'] = 'Kurzlebige, verschlüsselte Matrix-Zugriffstoken der Nutzer/innen, damit der Block in ihrem Namen handeln kann.';
$string['privacy:metadata:cache:roommembers'] = 'Anzeigenamen und Avatare der Mitglieder eines Kursraums, um Nachrichten zu beschriften.';
$string['privacy:metadata:matrix'] = 'Der Block liest und schreibt Chatnachrichten im Matrix-Raum des Kurses und handelt dabei als Nutzer/in über den Homeserver, der für den Matrix-Kommunikationsanbieter konfiguriert ist. Die Nachrichten selbst werden auf dem Matrix-Homeserver gespeichert, nicht in Moodle.';
$string['privacy:metadata:matrix:matrixuserid'] = 'Die Matrix-Nutzer-ID, wie sie vom Matrix-Kommunikationsanbieter angelegt wurde.';
$string['privacy:metadata:matrix:message'] = 'Der Text der Nachrichten, die die Nutzer/innen in den Kursraum senden.';
$string['privacy:metadata:matrix:timestamp'] = 'Der Zeitpunkt, zu dem jede Nachricht gesendet wurde.';

// Capabilities.
$string['matrixchat:addinstance'] = 'Neuen Kurschat-Block hinzufügen';
$string['matrixchat:post'] = 'Nachrichten im Kurschat schreiben';
$string['matrixchat:view'] = 'Kurschat anzeigen';

// Admin settings.
$string['settings:avoidpagebuttons'] = 'Platz für fixierte Schaltflächen der Seite lassen';
$string['settings:avoidpagebuttons_desc'] = 'Moodle und manche Themes fixieren Schaltflächen in der unteren Ecke des Fensters: die Hilfe im Seitenfuß, den Link zum Kommunikationsraum, „Nach oben“. Liegt eine solche Schaltfläche über dem Chat, wird der Block auf dieser Seite schmaler, damit die Schaltfläche zum Senden frei bleibt. Nur einschalten, wenn diese Schaltflächen in Ihrem Theme den Chat verdecken. Standardmäßig ist der Block so breit wie jeder andere Block.';
$string['settings:communicationheading'] = 'Matrix-Verbindung';
$string['settings:communicationheading_desc'] = 'Der Block verwendet die Homeserver-URL und das Admin-Zugriffstoken des <a href="{$a}">Matrix-Kommunikationsanbieters</a>. Das Kommunikationssubsystem muss aktiviert sein und der Kurs muss den Matrix-Anbieter verwenden.';
$string['settings:maxmessagelength'] = 'Maximale Nachrichtenlänge';
$string['settings:maxmessagelength_desc'] = 'Maximale Anzahl Zeichen einer einzelnen Nachricht, die aus dem Block gesendet wird.';
$string['settings:ownmessagesright'] = 'Eigene Nachrichten rechts';
$string['settings:ownmessagesright_desc'] = 'Nachrichten der angemeldeten Person rechts im Chat anzeigen, mit dem Profilbild rechts. Standardmäßig stehen alle Nachrichten links mit Profilbild und Name.';
$string['settings:pagesize'] = 'Nachrichten pro Seite';
$string['settings:pagesize_desc'] = 'Anzahl der Nachrichten, die beim Öffnen des Chats oder beim Hochscrollen auf einmal geladen werden.';
$string['settings:pollinterval'] = 'Abfrageintervall';
$string['settings:pollinterval_desc'] = 'Sekunden zwischen zwei Prüfungen auf neue Nachrichten, solange der Chat sichtbar ist. Fehlgeschlagene Prüfungen werden exponentiell bis auf fünf Minuten verzögert.';
$string['settings:tokenlifetime'] = 'Gültigkeit der Nutzertoken';
$string['settings:tokenlifetime_desc'] = 'Stunden, die ein über die Synapse-Admin-API erzeugtes Matrix-Zugriffstoken pro Nutzer/in gültig bleibt. Token werden verschlüsselt auf dem Server zwischengespeichert und nie an den Browser gesendet.';

// Instance configuration.
$string['config:height'] = 'Höhe des Nachrichtenbereichs';
$string['config:height_desc'] = 'CSS-Längenangabe wie 520px oder 70vh. Leer lassen für 520px in Seitenbereichen und 70vh in Inhaltsbereichen.';
$string['config:height_help'] = 'CSS-Längenangabe wie 520px oder 70vh. Leer lassen für 520px in Seitenbereichen und 70vh in Inhaltsbereichen.';
$string['config:title'] = 'Blocktitel';
$string['defaulttitle'] = 'Mein Chat';

// Block states.
$string['state:loading'] = 'Nachrichten werden geladen …';
$string['state:noaccess'] = 'Sie haben keinen Zugriff auf diesen Kurschat.';
$string['state:nomessages'] = 'Noch keine Nachrichten. Schreiben Sie die erste.';
$string['state:notconfigured'] = 'Dieser Kurs hat noch keinen Matrix-Chatraum. Aktivieren Sie das Kommunikationssubsystem, wählen Sie in den Kurseinstellungen den Matrix-Anbieter und warten Sie, bis der Raum angelegt wurde. Bis dahin ist der Block für Teilnehmer/innen ausgeblendet.';
$string['state:notenrolled'] = 'Der Kurschat steht nur eingeschriebenen Teilnehmer/innen zur Verfügung.';
$string['state:settingup'] = 'Der Chat wird eingerichtet. Bitte versuchen Sie es später erneut.';
$string['state:unreachable'] = 'Der Chatserver ist im Moment nicht erreichbar.';

// Chat UI.
$string['attach'] = 'Bild oder Datei anhängen';
$string['insertemoji'] = 'Emoji einfügen';
$string['chat'] = 'Chat';
$string['composerplaceholder'] = 'Nachricht verfassen …';
$string['edited'] = '(bearbeitet)';
$string['failedtosend'] = 'Konnte nicht gesendet werden.';
$string['filemessage'] = '[Datei: {$a}]';
$string['imagemessage'] = '[Bild]';
$string['loadolder'] = 'Ältere Nachrichten laden';
$string['membercount'] = '{$a} Mitglieder';
$string['membercountone'] = '1 Mitglied';
$string['messagedeleted'] = 'Nachricht gelöscht';
$string['messagelist'] = 'Chatnachrichten';
$string['messagestate:sending'] = 'Wird gesendet …';
$string['newmessages'] = 'Neue Nachrichten';
$string['retry'] = 'Erneut senden';
$string['send'] = 'Senden';
$string['sentat'] = 'Gesendet um {$a}';
$string['today'] = 'Heute';
$string['tryagain'] = 'Erneut versuchen';
$string['unsupportedmessage'] = '[Nicht unterstützter Nachrichtentyp]';
$string['yesterday'] = 'Gestern';
$string['you'] = 'Sie';

// Errors.
$string['error:emptymessage'] = 'Die Nachricht ist leer.';
$string['error:homeserverunreachable'] = 'Der Matrix-Homeserver ist nicht erreichbar.';
$string['error:invalidcursor'] = 'Ungültiger Paginierungs-Cursor.';
$string['error:matrixerror'] = 'Der Matrix-Homeserver hat einen Fehler zurückgegeben: {$a}';
$string['error:messagetoolong'] = 'Die Nachricht ist länger als {$a} Zeichen.';
$string['error:noaccess'] = 'Sie haben keinen Zugriff auf diesen Kurschat.';
$string['error:nomatrixuser'] = 'Der Chat wird eingerichtet. Bitte versuchen Sie es später erneut.';
$string['error:notconfigured'] = 'Dieser Kurs hat keinen Matrix-Chatraum.';
$string['error:notenrolled'] = 'Der Kurschat steht nur eingeschriebenen Teilnehmer/innen zur Verfügung.';
$string['error:notmember'] = 'Sie sind kein Mitglied des Kurschatraums.';
$string['error:tokenfailed'] = 'Für die aktuelle Nutzer/in konnte keine Matrix-Sitzung erzeugt werden.';

// Phase 2: uploads, emoji picker, read marker.
$string['matrixchat:upload'] = 'Bilder und Dateien in den Kurschat hochladen';
$string['settings:uploadheading'] = 'Uploads';
$string['settings:uploadheading_desc'] = 'Bilder und Dateien werden mit dem Konto der Nutzer/in in das Matrix-Medienrepository hochgeladen und nie in Moodle gespeichert. Nutzer/innen benötigen die Fähigkeit block/matrixchat:upload.';
$string['settings:maxuploadsize'] = 'Maximale Upload-Größe';
$string['settings:maxuploadsize_desc'] = 'Das Limit des Homeservers gilt zusätzlich, wenn es niedriger ist.';
$string['settings:allowedfiletypes'] = 'Erlaubte Dateitypen';
$string['settings:allowedfiletypes_desc'] = 'Dateitypen, die Teilnehmer/innen in den Chat hochladen dürfen.';
$string['download'] = '{$a} herunterladen';
$string['filesize'] = '{$a->name} ({$a->size})';
$string['imageof'] = 'Bild: {$a}';
$string['messagestate:uploading'] = 'Wird hochgeladen …';
$string['openimage'] = 'Bild in voller Größe öffnen';
$string['toggleemojipicker'] = 'Emoji-Auswahl ein-/ausblenden';
$string['unreadseparator'] = 'Ungelesene Nachrichten';
$string['error:filetoolarge'] = 'Die Datei ist größer als die erlaubten {$a}.';
$string['error:filetypenotallowed'] = 'Der Dateityp von „{$a}“ ist im Chat nicht erlaubt.';
$string['error:uploadfailed'] = 'Die Datei konnte nicht hochgeladen werden.';
$string['privacy:metadata:matrix:file'] = 'Bilder und Dateien, die die Nutzer/in in den Kursraum hochlädt.';

// Phase 3: reactions, replies, deletion, notifications, lightbox.
$string['matrixchat:deleteown'] = 'Eigene Nachrichten im Kurschat löschen';
$string['matrixchat:deleteany'] = 'Nachrichten anderer Teilnehmender im Kurschat löschen (Moderation)';
$string['messageprovider:newmessage'] = 'Neue Nachrichten in einem Kurschat';
$string['settings:notificationheading'] = 'Benachrichtigungen';
$string['settings:notificationheading_desc'] = 'Ein geplanter Vorgang prüft jeden Kursraum mit Chatblock auf neue Nachrichten und sendet pro Kurs und Durchlauf eine Moodle-Benachrichtigung an die Teilnehmer/innen (außer den Verfasser/innen). Die Kanäle steuern die Nutzer/innen in ihren Benachrichtigungseinstellungen.';
$string['settings:notificationsenabled'] = 'Teilnehmer/innen über neue Nachrichten benachrichtigen';
$string['settings:notificationsenabled_desc'] = 'Deaktivieren, damit der Vorgang nichts mehr versendet.';
$string['task:notifynewmessages'] = 'Teilnehmer/innen über neue Kurschat-Nachrichten benachrichtigen';
$string['notification:subject'] = '{$a->count} neue Nachricht(en) im Chat von {$a->course}';
$string['notification:subjectone'] = 'Neue Nachricht im Chat von {$a->course}';
$string['notification:full'] = '{$a->count} neue Nachricht(en) im Chat von „{$a->course}“. Zuletzt von {$a->sender}: {$a->excerpt}';
$string['notification:small'] = '{$a->sender}: {$a->excerpt}';
$string['notification:open'] = 'Kurschat öffnen';
$string['addreaction'] = 'Reaktion hinzufügen';
$string['cancelreply'] = 'Antwort abbrechen';
$string['deletemessage'] = 'Nachricht löschen';
$string['deletemessageconfirm'] = 'Diese Nachricht für alle löschen? Das kann nicht rückgängig gemacht werden.';
$string['deleteothermessageconfirm'] = 'Diese Nachricht von {$a} für alle löschen? Das kann nicht rückgängig gemacht werden.';
$string['reactedby'] = '{$a->key} von {$a->names}';
$string['reactremove'] = 'Eigene Reaktion {$a} entfernen';
$string['reactadd'] = 'Mit {$a} reagieren';
$string['reply'] = 'Antworten';
$string['replyingto'] = 'Antwort an {$a}';
$string['quotedmessage'] = 'Beantwortete Nachricht';
$string['quoteunavailable'] = 'Nachricht nicht geladen';
$string['jumptomessage'] = 'Zur beantworteten Nachricht springen';
$string['error:notownevent'] = 'Sie können nur eigene Nachrichten und Reaktionen löschen.';
$string['error:moderationforbidden'] = 'Der Chatserver erlaubt Ihnen noch nicht, Nachrichten anderer Teilnehmender zu löschen. Moderationsrechte im Chatraum erhalten Rollen mit der Fähigkeit communication/matrix:moderator; die Änderung kann einige Minuten dauern.';
$string['error:invalidreaction'] = 'Ungültige Reaktion.';

// Moderation, notifications, encrypted rooms (0.4.0).
$string['eventmessagedeleted'] = 'Chatnachricht gelöscht';
$string['notifytoggle'] = 'Über neue Nachrichten in diesem Chat benachrichtigen';
$string['notificationson'] = 'Sie werden über neue Nachrichten in diesem Chat benachrichtigt. Wie (Web, Mobile App, E-Mail), legen Ihre Mitteilungseinstellungen fest.';
$string['notificationsoff'] = 'Benachrichtigungen für diesen Chat sind ausgeschaltet.';
$string['privacy:metadata:preference:notify'] = 'Ob die Person die Benachrichtigungen über neue Nachrichten im Chat eines Kurses ausgeschaltet hat (eine Einstellung pro Kurs).';
$string['privacy:preference:notify'] = 'Benachrichtigungen über den Chat des Kurses {$a}';
$string['error:encrypted'] = 'Der Chatraum des Kurses ist Ende-zu-Ende-verschlüsselt.';
$string['state:encrypted'] = 'Der Chatraum dieses Kurses ist Ende-zu-Ende-verschlüsselt und kann hier deshalb nicht angezeigt werden. Bitte nutzen Sie für diesen Raum eine Matrix-App wie Element. Von Moodle erstellte Räume sind nicht verschlüsselt; Administrator/innen finden Details in der Plugin-Dokumentation.';

// 0.4.1: image viewer.
$string['imageviewer'] = 'Bildansicht';
$string['viewerclose'] = 'Schließen';
$string['viewerdownload'] = 'Herunterladen';
$string['vieweropen'] = 'In neuem Tab öffnen';
$string['viewerprevious'] = 'Vorheriges Bild';
$string['viewernext'] = 'Nächstes Bild';
$string['viewercounter'] = '{$a->index} / {$a->total}';
$string['viewerposition'] = 'Bild {$a->index} von {$a->total}: {$a->name}';

// 0.6.0: editing own messages.
$string['matrixchat:editown'] = 'Eigene Nachrichten im Kurschat bearbeiten';
$string['editmessage'] = 'Nachricht bearbeiten';
$string['editingmessage'] = 'Nachricht wird bearbeitet';
$string['canceledit'] = 'Bearbeiten abbrechen';
$string['saveedit'] = 'Änderungen speichern';
$string['error:noteditable'] = 'Sie können nur eigene Textnachrichten bearbeiten.';

// 0.7.0: recreate course rooms after the homeserver was replaced.
$string['repair:menu'] = 'Matrix-Kurschat: fehlende Räume neu anlegen';
$string['repair:title'] = 'Fehlende Kursräume neu anlegen';
$string['repair:intro'] = 'Verwenden Sie diese Seite, nachdem der Matrix-Homeserver ersetzt oder umbenannt wurde. Moodle kennt dann noch die Raum-IDs des alten Servers: Die Chats dieser Kurse funktionieren nicht mehr und ihre Kommunikationsaufgaben schlagen fehl. Die Seite fragt den Homeserver, welche der gespeicherten Kursräume er kennt. Räume, die auf dem Homeserver vorhanden sind, werden nie verändert.';
$string['repair:notavailable'] = 'Das Kommunikationssubsystem oder der Matrix-Anbieter ist nicht konfiguriert.';
$string['repair:norooms'] = 'Noch kein Kurs hat einen Matrix-Raum.';
$string['repair:summary'] = 'In Moodle gespeicherte Kursräume: {$a->total}. Davon fehlen auf {$a->server}: {$a->missing}.';
$string['repair:nothing'] = 'Alle gespeicherten Kursräume sind auf dem Homeserver vorhanden. Es ist nichts zu tun.';
$string['repair:missingheading'] = 'Kurse, deren Raum fehlt';
$string['repair:inactive'] = '{$a} (Kommunikation ausgeschaltet)';
$string['repair:button'] = 'Fehlende Räume neu anlegen ({$a})';
$string['repair:confirm'] = 'Betroffene Kurse: {$a->missing}. Moodle vergisst die gespeicherten Raum-IDs dieser Kurse und legt auf {$a->server} neue, leere Räume an. Alle eingeschriebenen Personen werden mit den nächsten Cron-Läufen erneut eingeladen. Nachrichten der alten Räume werden nicht übernommen. Dies kann nicht rückgängig gemacht werden.';
$string['repair:done'] = 'Zurückgesetzte Kursräume: {$a}. Cron legt die neuen Räume an und lädt die Teilnehmer/innen ein; das dauert ein bis zwei Läufe.';
$string['repair:error'] = 'Der Homeserver konnte nicht geprüft werden, es wurde nichts geändert. {$a}';
$string['settings:repairheading'] = 'Wartung';
$string['settings:repairheading_desc'] = 'Nachdem der Matrix-Homeserver ersetzt oder umbenannt wurde, existieren die in Moodle gespeicherten Kursräume nicht mehr: <a href="{$a}">fehlende Kursräume neu anlegen</a>.';
$string['eventroomreset'] = 'Kurschat-Raum zurückgesetzt';
$string['repair:pending'] = 'Kursräume, die Cron noch anlegen muss: {$a}.';

// 0.7.2: settings link while the communication subsystem is disabled.
$string['settings:communicationheading_disabled'] = 'Der Block verwendet die Homeserver-URL und das Admin-Zugriffstoken des Matrix-Kommunikationsanbieters. Das Kommunikationssubsystem ist noch nicht aktiviert: Aktivieren Sie es in den <a href="{$a}">experimentellen Einstellungen</a> und konfigurieren Sie danach den Matrix-Anbieter.';
