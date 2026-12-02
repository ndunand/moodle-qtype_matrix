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

namespace qtype_matrix\db;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use context_course;
use qtype_matrix;
use qtype_matrix_test_helper;

global $CFG;
require_once $CFG->dirroot . '/question/type/matrix/tests/helper.php';

/**
 * Unit tests for the files handling of question_matrix_store.
 *
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_matrix\db\question_matrix_store::class)]
final class question_matrix_store_test extends advanced_testcase {

    public function test_orphaned_file_areas(): void {
        global $DB;
        $this->resetAfterTest();
        $coregenerator = $this->getDataGenerator();
        /** @var \core_question_generator $qgenerator */
        $qgenerator = $coregenerator->get_plugin_generator('core_question');
        $course = $coregenerator->create_course();
        $coursecontext = context_course::instance($course->id);
        $qcat = $qgenerator->create_question_category(['contextid' => $coursecontext->id]);
        $question = $qgenerator->create_question('matrix', 'default', ['category' => $qcat->id]);
        $fileareas = qtype_matrix_test_helper::add_files_to_matrix_question($question->id, $qcat->contextid);

        $store = new question_matrix_store();
        $this->assertEquals([], $store->get_orphaned_file_areas());

        // Remove one row and one column without their files (as before delete_question() deleted them).
        $matrix = qtype_matrix::retrieve_matrix($question->id);
        $orphanrowid = (int) array_key_first($matrix->rows);
        $orphancolid = (int) array_key_first($matrix->cols);
        $DB->delete_records('qtype_matrix_weights', ['rowid' => $orphanrowid]);
        $DB->delete_records('qtype_matrix_weights', ['colid' => $orphancolid]);
        $DB->delete_records('qtype_matrix_rows', ['id' => $orphanrowid]);
        $DB->delete_records('qtype_matrix_cols', ['id' => $orphancolid]);

        $expected = [];
        foreach (qtype_matrix::row_file_areas() as $filearea) {
            $expected[] = $filearea . '/' . $orphanrowid;
        }
        foreach (qtype_matrix::col_file_areas() as $filearea) {
            $expected[] = $filearea . '/' . $orphancolid;
        }
        $orphans = $store->get_orphaned_file_areas();
        $found = [];
        foreach ($orphans as $orphan) {
            $this->assertEquals($qcat->contextid, $orphan->contextid);
            $this->assertEquals(1, $orphan->nbfiles);
            $found[] = $orphan->filearea . '/' . $orphan->itemid;
        }
        sort($expected);
        sort($found);
        $this->assertEquals($expected, $found);

        $this->assertEquals(count($expected), $store->delete_orphaned_file_areas());
        $this->assertEquals([], $store->get_orphaned_file_areas());

        // The files of the remaining rows/cols are untouched.
        foreach ($fileareas as [$filearea, $itemid]) {
            $isorphan = in_array($filearea . '/' . $itemid, $expected);
            $this->assertEquals(
                $isorphan ? [] : ["{$filearea}_{$itemid}.txt"],
                qtype_matrix_test_helper::get_matrix_filenames($qcat->contextid, $filearea, $itemid)
            );
        }
    }
}
