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
 * qtype_matrix lib.
 *
 * @package     qtype_matrix
 * @author      Pierre Guarnieri (pierre.guarnieri@unil.ch)
 * @copyright   2026 {@link https://www.unil.ch}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

function qtype_matrix_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $CFG;

    require_once($CFG->libdir . '/questionlib.php');

    question_pluginfile(
        $course,
        $context,
        'qtype_matrix',
        $filearea,
        $args,
        $forcedownload,
        $options
    );
}