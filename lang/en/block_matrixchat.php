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
 * English language strings for block_matrixchat.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Course chat (Matrix)';
$string['privacy:metadata:cache:usertokens'] = 'Short-lived, encrypted Matrix access tokens of users, so that the block can act on their behalf.';
$string['privacy:metadata:cache:roommembers'] = 'Display names and avatars of the members of a course room, used to label messages.';
$string['privacy:metadata:matrix'] = 'The block reads and writes chat messages in the Matrix room of the course, acting as the user through the homeserver configured for the Matrix communication provider. The messages themselves are stored on the Matrix homeserver, not in Moodle.';
$string['privacy:metadata:matrix:matrixuserid'] = 'The Matrix user id of the user, as created by the Matrix communication provider.';
$string['privacy:metadata:matrix:message'] = 'The text of the messages the user sends to the course room.';
$string['privacy:metadata:matrix:timestamp'] = 'The time at which each message was sent.';

// Capabilities.
$string['matrixchat:addinstance'] = 'Add a new course chat block';
$string['matrixchat:post'] = 'Post messages to the course chat';
$string['matrixchat:view'] = 'View the course chat';

// Admin settings.
$string['settings:avoidpagebuttons'] = 'Make room for pinned page buttons';
$string['settings:avoidpagebuttons_desc'] = 'Moodle and some themes pin buttons to the bottom corner of the window: the footer help, the link to the communication room, "back to top". Where such a button lies on top of the chat, the block gets narrower on that side, so that the send button stays free. Turn this on only if these buttons cover the chat in your theme. By default the block is as wide as every other block.';
$string['settings:communicationheading'] = 'Matrix connection';
$string['settings:communicationheading_desc'] = 'The block reuses the homeserver URL and the admin access token of the <a href="{$a}">Matrix communication provider</a>. The communication subsystem must be enabled and the course must use the Matrix provider.';
$string['settings:maxmessagelength'] = 'Maximum message length';
$string['settings:maxmessagelength_desc'] = 'Maximum number of characters of a single message sent from the block.';
$string['settings:ownmessagesright'] = 'Own messages on the right';
$string['settings:ownmessagesright_desc'] = 'Show the messages of the current user on the right side of the chat, with the avatar on the right. By default all messages are aligned left with avatar and name.';
$string['settings:pagesize'] = 'Messages per page';
$string['settings:pagesize_desc'] = 'Number of messages loaded at once when opening the chat or scrolling up.';
$string['settings:pollinterval'] = 'Poll interval';
$string['settings:pollinterval_desc'] = 'Seconds between two checks for new messages while the chat is visible. Failed checks back off exponentially up to five minutes.';
$string['settings:tokenlifetime'] = 'User token lifetime';
$string['settings:tokenlifetime_desc'] = 'Hours a per-user Matrix access token obtained through the Synapse admin API stays valid. Tokens are cached encrypted on the server and never sent to the browser.';

// Instance configuration.
$string['config:height'] = 'Height of the message area';
$string['config:height_desc'] = 'CSS length such as 520px or 70vh. Leave empty to use 520px in side regions and 70vh in content regions.';
$string['config:height_help'] = 'CSS length such as 520px or 70vh. Leave empty to use 520px in side regions and 70vh in content regions.';
$string['config:title'] = 'Block title';
$string['defaulttitle'] = 'My chat';

// Block states.
$string['state:loading'] = 'Loading messages …';
$string['state:noaccess'] = 'You don\'t have access to this course chat.';
$string['state:nomessages'] = 'No messages yet. Be the first to write something.';
$string['state:notconfigured'] = 'This course has no Matrix chat room yet. Enable the communication subsystem, choose the Matrix provider in the course settings and wait for the room to be created. The block is hidden from participants until then.';
$string['state:notenrolled'] = 'The course chat is only available to enrolled participants.';
$string['state:settingup'] = 'The chat is being set up. Please try again later.';
$string['state:unreachable'] = 'The chat server cannot be reached at the moment.';

// Chat UI.
$string['attach'] = 'Attach an image or file';
$string['insertemoji'] = 'Insert an emoji';
$string['chat'] = 'Chat';
$string['composerplaceholder'] = 'Write a message …';
$string['edited'] = '(edited)';
$string['failedtosend'] = 'Could not be sent.';
$string['filemessage'] = '[File: {$a}]';
$string['imagemessage'] = '[Image]';
$string['loadolder'] = 'Load older messages';
$string['membercount'] = '{$a} members';
$string['membercountone'] = '1 member';
$string['messagedeleted'] = 'Message deleted';
$string['messagelist'] = 'Chat messages';
$string['messagestate:sending'] = 'Sending …';
$string['newmessages'] = 'New messages';
$string['retry'] = 'Retry';
$string['send'] = 'Send';
$string['sentat'] = 'Sent at {$a}';
$string['today'] = 'Today';
$string['tryagain'] = 'Try again';
$string['unsupportedmessage'] = '[Unsupported message type]';
$string['yesterday'] = 'Yesterday';
$string['you'] = 'You';

// Errors (also used as error codes by the JavaScript).
$string['error:emptymessage'] = 'The message is empty.';
$string['error:homeserverunreachable'] = 'The Matrix homeserver cannot be reached.';
$string['error:invalidcursor'] = 'Invalid pagination cursor.';
$string['error:matrixerror'] = 'The Matrix homeserver returned an error: {$a}';
$string['error:messagetoolong'] = 'The message is longer than {$a} characters.';
$string['error:noaccess'] = 'You don\'t have access to this course chat.';
$string['error:nomatrixuser'] = 'The chat is being set up. Please try again later.';
$string['error:notconfigured'] = 'This course has no Matrix chat room.';
$string['error:notenrolled'] = 'The course chat is only available to enrolled participants.';
$string['error:notmember'] = 'You are not a member of the course chat room.';
$string['error:tokenfailed'] = 'Could not obtain a Matrix session for the current user.';

// Phase 2: uploads, emoji picker, read marker.
$string['matrixchat:upload'] = 'Upload images and files to the course chat';
$string['settings:uploadheading'] = 'Uploads';
$string['settings:uploadheading_desc'] = 'Images and files are uploaded to the Matrix media repository with the account of the user and never stored in Moodle. Users need the capability block/matrixchat:upload.';
$string['settings:maxuploadsize'] = 'Maximum upload size';
$string['settings:maxuploadsize_desc'] = 'The homeserver limit applies in addition when it is lower.';
$string['settings:allowedfiletypes'] = 'Allowed file types';
$string['settings:allowedfiletypes_desc'] = 'File types participants may upload to the chat.';
$string['download'] = 'Download {$a}';
$string['filesize'] = '{$a->name} ({$a->size})';
$string['imageof'] = 'Image: {$a}';
$string['messagestate:uploading'] = 'Uploading …';
$string['openimage'] = 'Open image in full size';
$string['toggleemojipicker'] = 'Toggle emoji picker';
$string['unreadseparator'] = 'Unread messages';
$string['error:filetoolarge'] = 'The file is larger than the allowed {$a}.';
$string['error:filetypenotallowed'] = 'The file type of "{$a}" is not allowed in the chat.';
$string['error:uploadfailed'] = 'The file could not be uploaded.';
$string['privacy:metadata:matrix:file'] = 'Images and files the user uploads to the course room.';

// Phase 3: reactions, replies, deletion, notifications, lightbox.
$string['matrixchat:deleteown'] = 'Delete own messages in the course chat';
$string['matrixchat:deleteany'] = 'Delete messages of other participants in the course chat (moderation)';
$string['messageprovider:newmessage'] = 'New messages in a course chat';
$string['settings:notificationheading'] = 'Notifications';
$string['settings:notificationheading_desc'] = 'A scheduled task checks every course room with a chat block for new messages and sends one Moodle notification per course and run to the participants (except the authors). Users control the channels in their notification preferences.';
$string['settings:notificationsenabled'] = 'Notify participants about new messages';
$string['settings:notificationsenabled_desc'] = 'Uncheck to stop the notification task from sending anything.';
$string['task:notifynewmessages'] = 'Notify participants about new course chat messages';
$string['notification:subject'] = '{$a->count} new message(s) in the chat of {$a->course}';
$string['notification:subjectone'] = 'New message in the chat of {$a->course}';
$string['notification:full'] = '{$a->count} new message(s) in the chat of "{$a->course}". Latest from {$a->sender}: {$a->excerpt}';
$string['notification:small'] = '{$a->sender}: {$a->excerpt}';
$string['notification:open'] = 'Open the course chat';
$string['addreaction'] = 'Add a reaction';
$string['cancelreply'] = 'Cancel reply';
$string['deletemessage'] = 'Delete message';
$string['deletemessageconfirm'] = 'Delete this message for everyone? This cannot be undone.';
$string['deleteothermessageconfirm'] = 'Delete this message of {$a} for everyone? This cannot be undone.';
$string['reactedby'] = '{$a->key} by {$a->names}';
$string['reactremove'] = 'Remove your reaction {$a}';
$string['reactadd'] = 'React with {$a}';
$string['reply'] = 'Reply';
$string['replyingto'] = 'Replying to {$a}';
$string['quotedmessage'] = 'Replied-to message';
$string['quoteunavailable'] = 'Message not loaded';
$string['jumptomessage'] = 'Jump to the replied-to message';
$string['error:notownevent'] = 'You can only delete your own messages and reactions.';
$string['error:moderationforbidden'] = 'The chat server does not allow you to delete messages of other participants yet. Moderator rights in the chat room are granted to roles with the capability communication/matrix:moderator; the change may take a few minutes.';
$string['error:invalidreaction'] = 'Invalid reaction.';

// Moderation, notifications, encrypted rooms (0.4.0).
$string['eventmessagedeleted'] = 'Chat message deleted';
$string['notifytoggle'] = 'Notify me about new messages in this chat';
$string['notificationson'] = 'You will be notified about new messages in this chat. Your notification preferences decide how (web, mobile app, e-mail).';
$string['notificationsoff'] = 'Notifications about this chat are off.';
$string['privacy:metadata:preference:notify'] = 'Whether the user turned the notifications about new messages in the chat of a course off (one preference per course).';
$string['privacy:preference:notify'] = 'Notifications about the chat of the course {$a}';
$string['error:encrypted'] = 'The course chat room is end-to-end encrypted.';
$string['state:encrypted'] = 'The chat room of this course is end-to-end encrypted, so it cannot be shown here. Please use a Matrix app such as Element for this room. Rooms created by Moodle are not encrypted; administrators can find details in the plugin documentation.';

// 0.4.1: image viewer.
$string['imageviewer'] = 'Image viewer';
$string['viewerclose'] = 'Close';
$string['viewerdownload'] = 'Download';
$string['vieweropen'] = 'Open in a new tab';
$string['viewerprevious'] = 'Previous image';
$string['viewernext'] = 'Next image';
$string['viewercounter'] = '{$a->index} / {$a->total}';
$string['viewerposition'] = 'Image {$a->index} of {$a->total}: {$a->name}';

// 0.6.0: editing own messages.
$string['matrixchat:editown'] = 'Edit own messages in the course chat';
$string['editmessage'] = 'Edit message';
$string['editingmessage'] = 'Editing message';
$string['canceledit'] = 'Cancel editing';
$string['saveedit'] = 'Save changes';
$string['error:noteditable'] = 'Only your own text messages can be edited.';

// 0.7.0: recreate course rooms after the homeserver was replaced.
$string['repair:menu'] = 'Matrix course chat: recreate missing rooms';
$string['repair:title'] = 'Recreate missing course rooms';
$string['repair:intro'] = 'Use this page after the Matrix homeserver was replaced or renamed. Moodle still holds the room IDs of the old server, so the chats of these courses stop working and their communication tasks fail. The page asks the homeserver which of the stored course rooms it knows. Rooms that exist on the homeserver are never changed.';
$string['repair:notavailable'] = 'The communication subsystem or the Matrix provider is not configured.';
$string['repair:norooms'] = 'No course has a Matrix room yet.';
$string['repair:summary'] = 'Course rooms stored in Moodle: {$a->total}. Missing on {$a->server}: {$a->missing}.';
$string['repair:nothing'] = 'All stored course rooms exist on the homeserver. Nothing to do.';
$string['repair:missingheading'] = 'Courses whose room is missing';
$string['repair:inactive'] = '{$a} (communication switched off)';
$string['repair:button'] = 'Recreate missing rooms ({$a})';
$string['repair:confirm'] = 'Courses affected: {$a->missing}. Moodle will forget the stored room IDs of these courses and create new, empty rooms on {$a->server}. All enrolled participants are invited again by the next cron runs. Messages of the old rooms are not transferred. This cannot be undone.';
$string['repair:done'] = 'Course rooms reset: {$a}. Cron creates the new rooms and invites the participants; this takes one or two runs.';
$string['repair:error'] = 'The homeserver could not be checked, nothing was changed. {$a}';
$string['settings:repairheading'] = 'Maintenance';
$string['settings:repairheading_desc'] = 'After the Matrix homeserver was replaced or renamed, the course rooms stored in Moodle no longer exist: <a href="{$a}">recreate missing course rooms</a>.';
$string['eventroomreset'] = 'Course chat room reset';
$string['repair:pending'] = 'Course rooms waiting to be created by cron: {$a}.';

// 0.7.2: settings link while the communication subsystem is disabled.
$string['settings:communicationheading_disabled'] = 'The block reuses the homeserver URL and the admin access token of the Matrix communication provider. The communication subsystem is not enabled yet: enable it in the <a href="{$a}">experimental settings</a>, then configure the Matrix provider.';
