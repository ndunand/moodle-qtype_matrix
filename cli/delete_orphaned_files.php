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
 * List, and optionally delete, the qtype_matrix files whose row or column no longer exists.
 *
 * @package     qtype_matrix
 * @copyright   2026 {@link https://www.unil.ch}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use qtype_matrix\db\question_matrix_store;

[$options, $unrecognized] = cli_get_params(
    ['delete' => false, 'help' => false],
    ['h' => 'help']
);

if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognized)));
}

if ($options['help']) {
    echo "List the qtype_matrix file areas whose row or column no longer exists.

Without --delete, nothing is changed (dry run).

Options:
--delete      Delete the orphaned file areas
-h, --help    Print this help

Example:
\$ sudo -u www-data php question/type/matrix/cli/delete_orphaned_files.php
\$ sudo -u www-data php question/type/matrix/cli/delete_orphaned_files.php --delete
";
    exit(0);
}

$store = new question_matrix_store();
$areas = $store->get_orphaned_file_areas();

if (!$areas) {
    cli_writeln('No orphaned file area found.');
    exit(0);
}

foreach ($areas as $area) {
    cli_writeln("contextid={$area->contextid} filearea={$area->filearea} itemid={$area->itemid} files={$area->nbfiles}");
}
cli_writeln(count($areas) . ' orphaned file area(s) found.');

if (!$options['delete']) {
    cli_writeln('Dry run: nothing deleted. Use --delete to delete them.');
    exit(0);
}

$deleted = $store->delete_orphaned_file_areas();
cli_writeln("{$deleted} file area(s) deleted.");
exit(0);
