# Upgrading this plugin to a new Moodle release

Checks that are specific to this plugin. They come on top of the usual steps
of a plugin upgrade (compatibility branch, code checker, tests, release).

## Upstream changes

The block builds on parts of Moodle core that are not a public API. Compare
these files between the old and the new core release before anything else:

| Core file (under `public/`) | What the block relies on | Where |
| --- | --- | --- |
| `communication/classes/task/*.php` | Custom data of the queued ad hoc tasks: `id`, and since Moodle 5.x `commid` plus `userids` for the tasks that add or remove members | `classes/local/room_repair.php` |
| `communication/classes/helper.php` | `update_course_communication_instance()` creates the room again | `classes/local/room_repair.php` |
| `communication/classes/api.php`, `processor.php` | `load_by_instance()`, `get_processor()`, `is_instance_active()`, `get_room_provider()`, `is_available()`, `is_provider_available()` | `classes/local/room_resolver.php` |
| `communication/provider/matrix/classes/matrix_user_manager.php` | `get_matrixid_from_moodle()`, the profile field with the Matrix ID | `classes/local/user_mapper.php` |
| `communication/provider/matrix/classes/communication_feature.php` | `get_room_id()`; rooms are created unencrypted and members are invited, not joined | `classes/local/room_resolver.php`, `classes/local/course_chat.php` |
| `communication/provider/matrix/settings.php` | Settings `matrixhomeserverurl` and `matrixaccesstoken`; the settings section is called `communication_matrix` | `classes/local/matrix_client.php`, `settings.php` |
| `lib/db/install.xml`, `communication/provider/matrix/db/install.xml` | Tables `communication`, `communication_user`, `matrix_room` | `classes/local/room_repair.php` |
| `admin/settings/development.php` | Section `experimentalsettings` with the setting `enablecommunicationsubsystem` | `settings.php` |
| `lib/templates/emoji/picker.mustache`, `emoji_row.mustache` | The picker buttons have no `type`, so inside the composer form they would submit it | `amd/src/composer.js` |

Also re-check the two statements in the README that describe core behaviour:
group mode at course level (one room per group, nobody left in the course
room) and the failing power level update in rooms of version 12.

## Visual checks

Look at these in the light and in the dark colour mode of Boost:

- the block in a side region (narrow layout) and in a content region (wide
  layout), with messages of both kinds: own and of others;
- the emoji picker, the reply bar, the edit mode of the composer;
- the full screen image viewer (dark in both modes on purpose);
- the settings page and the page "recreate missing rooms".

The stylesheet names no colours of its own except in the image viewer; all
others come from Bootstrap CSS variables.

## Manual tests

The Behat scenarios use a homeserver that cannot be reached, so they cover
the shell of the block, the settings and the access rules, not the chat
itself. With a real Synapse behind the Matrix provider, check at least:

- a course gets its room and its members when the communication provider is
  switched on (cron has to run);
- send, edit and delete a message, react, reply, upload an image and a file;
- a second participant receives the message without reloading the page;
- the page "recreate missing rooms" lists a room that the homeserver does
  not know and creates it again.

## Version numbers

The branch for Moodle 4.5 was released with date based version numbers
(`20261124xx`). The first release for Moodle 5.3 therefore could not take
the version number of the core release (`2026100500`): a site that upgrades
from Moodle 4.5 to 5.3 would be refused as a plugin downgrade. The 5.3
branch starts at `2026121400`. Later releases on the 4.5 branch must stay
below that number.
