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
use Exception;

/**
 * Unit tests for the all grading class.
 */
class migration_utils_test extends advanced_testcase {

    public function test_extract_row_id():void {
        $this->assertEquals(123, stepdata_migration_utils::extract_row_id('cell123'));
        $this->assertEquals(123, stepdata_migration_utils::extract_row_id('cell123_234'));
        $this->assertEquals(0, stepdata_migration_utils::extract_row_id('cell0_3'));
        $this->assertEquals(0, stepdata_migration_utils::extract_row_id('_order'));
    }

    public function test_extract_col_id():void {
        $this->assertEquals(456, stepdata_migration_utils::extract_col_id('cell123', '456'));
        $this->assertEquals(456, stepdata_migration_utils::extract_col_id('cell0', '456'));
        $this->assertEquals(234, stepdata_migration_utils::extract_col_id('cell123_234', '1'));
        $this->assertEquals(3, stepdata_migration_utils::extract_col_id('cell0_3', '1'));
        $this->assertEquals(0, stepdata_migration_utils::extract_col_id('_order', '1,2,3,4'));
    }

    public function test_to_new_name():void {
        $defaultorder = [4, 5, 6, 7];
        $defaultcols = [8, 9, 10, 11];
        $this->assertEquals('row0col0', stepdata_migration_utils::to_new_name(
            'cell4', '8', $defaultorder, $defaultcols
        ));
    }

    /**
     * @dataProvider to_new_name_exception_data_provider
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('to_new_name_exception_data_provider')]
    public function test_to_new_name_and_value_exceptions(
        $stepdataname,
        $stepdatavalue,
        $attemptorder,
        $cols
    ):void {
        $this->expectExceptionMessage(
            get_string_manager()->get_string(stepdata_migration_utils::ERRORCODE_BADDATA, 'qtype_matrix')
        );
        stepdata_migration_utils::to_new_name($stepdataname, $stepdatavalue, $attemptorder, $cols);
    }

    public static function to_new_name_exception_data_provider() {
        $defaultorder = [4,5,6,7];
        $defaultcols = [8,9,10,11];
        $goodcolid = '8';
        $badid = '12';
        $goodrowid = '4';
        return [
            'Missing rowid in name' => ['cell', $goodcolid, $defaultorder, $defaultcols],
            'Single, bad data in name' => ['cellbad', $goodcolid, $defaultorder, $defaultcols],
            'Single, no colid in value' => ['cell'.$goodrowid, 'bad', $defaultorder, $defaultcols],
            'Multiple, missing colid in name' => ['cell'.$goodrowid.'_', $goodcolid, $defaultorder, $defaultcols],
            'Multiple, bad data in name' => ['cell'.$goodrowid.'_bad', $goodcolid, $defaultorder, $defaultcols],
            'No attemptorder' => ['cell'.$goodrowid, $goodcolid, [], $defaultcols],
            'No cols' => ['cell'.$goodrowid, $goodcolid, $defaultorder, []],
            'Name rowid not in order' => ['cell'.$badid, $goodcolid, $defaultorder, $defaultcols],
            'Single, value colid not in cols' => ['cell'.$goodrowid, $badid, $defaultorder, $defaultcols],
            'Multiple, name colid not in cols' => ['cell'.$goodrowid.'_'.$badid, '1', $defaultorder, $defaultcols],
        ];
    }

    /**
     * Creates a matrix question (2 rows, 2 cols) with $nrcelldata attempts in the old cell based format.
     *
     * Each attempt holds one _order record and one cell record, alternating single (cellR = C)
     * and multiple (cellR_C = 1) style.
     *
     * @param int $nrcelldata Number of old cell step data records to create.
     * @return array [questionid, expected new names indexed by step data id]
     */
    private function create_old_format_attempts(int $nrcelldata): array {
        global $DB;
        $questionid = $DB->insert_record('question', (object) [
            'name' => 'Matrix', 'questiontext' => '', 'generalfeedback' => '',
            'qtype' => 'matrix', 'stamp' => make_unique_id_code(),
        ]);
        $matrixid = $DB->insert_record('qtype_matrix', (object) ['questionid' => $questionid, 'grademethod' => 'kprime']);
        $rowids = [];
        $colids = [];
        for ($i = 0; $i < 2; $i++) {
            $rowids[] = $DB->insert_record('qtype_matrix_rows', (object) ['matrixid' => $matrixid, 'shorttext' => 'r' . $i]);
            $colids[] = $DB->insert_record('qtype_matrix_cols', (object) ['matrixid' => $matrixid, 'shorttext' => 'c' . $i]);
        }
        $usageid = $DB->insert_record('question_usages', (object) [
            'contextid' => \context_system::instance()->id, 'component' => 'core_question_preview',
            'preferredbehaviour' => 'deferredfeedback',
        ]);
        // Shuffled row order for the attempts: second row is displayed first.
        $order = [$rowids[1], $rowids[0]];
        $expected = [];
        for ($i = 0; $i < $nrcelldata; $i++) {
            $attemptid = $DB->insert_record('question_attempts', (object) [
                'questionusageid' => $usageid, 'slot' => $i + 1, 'behaviour' => 'deferredfeedback',
                'questionid' => $questionid, 'maxmark' => 1, 'minfraction' => 0, 'timemodified' => time(),
            ]);
            $stepid = $DB->insert_record('question_attempt_steps', (object) [
                'questionattemptid' => $attemptid, 'sequencenumber' => 0, 'state' => 'todo', 'timecreated' => time(),
            ]);
            $DB->insert_record('question_attempt_step_data', (object) [
                'attemptstepid' => $stepid, 'name' => '_order', 'value' => implode(',', $order),
            ]);
            $rowindex = $i % 2;
            $colindex = intdiv($i, 2) % 2;
            if ($i % 3) {
                $name = 'cell' . $order[$rowindex];
                $value = (string) $colids[$colindex];
            } else {
                $name = 'cell' . $order[$rowindex] . '_' . $colids[$colindex];
                $value = '1';
            }
            $stepdataid = $DB->insert_record('question_attempt_step_data', (object) [
                'attemptstepid' => $stepid, 'name' => $name, 'value' => $value,
            ]);
            $expected[$stepdataid] = 'row' . $rowindex . 'col' . $colindex;
        }
        return [$questionid, $expected];
    }

    /**
     * Every migratable record must be migrated, including the last partial update chunk (issue #156).
     *
     * @dataProvider migrate_stepdata_data_provider
     * @param int $nrcelldata
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('migrate_stepdata_data_provider')]
    public function test_migrate_stepdata(int $nrcelldata): void {
        global $DB;
        $this->resetAfterTest();
        [$questionid, $expected] = $this->create_old_format_attempts($nrcelldata);
        $this->assertEquals($nrcelldata, stepdata_migration_utils::count_old_stepdata());

        $matrixinfos = stepdata_migration_utils::extract_matrixinfos([$questionid]);
        $nrmigrated = stepdata_migration_utils::migrate_stepdata($matrixinfos, [$questionid]);

        $this->assertEquals($nrcelldata, $nrmigrated);
        $this->assertEquals(0, stepdata_migration_utils::count_old_stepdata());
        [$insql, $params] = $DB->get_in_or_equal(array_keys($expected));
        $records = $DB->get_records_select('question_attempt_step_data', 'id ' . $insql, $params);
        foreach ($expected as $stepdataid => $newname) {
            $this->assertEquals($newname, $records[$stepdataid]->name);
            $this->assertEquals('1', $records[$stepdataid]->value);
        }
        // The _order records must be left untouched.
        $this->assertEquals($nrcelldata, $DB->count_records('question_attempt_step_data', ['name' => '_order']));
    }

    public static function migrate_stepdata_data_provider(): array {
        return [
            'Less than one chunk' => [3],
            'Exactly one chunk' => [100],
            'One chunk and a partial one' => [150],
        ];
    }

    /**
     * The full migration only touches old format records and can safely be run again.
     *
     * @return void
     */
    public function test_migrate_all_stepdata_is_idempotent(): void {
        $this->resetAfterTest();
        $this->create_old_format_attempts(7);

        $this->assertEquals(7, stepdata_migration_utils::migrate_all_stepdata(false));
        $this->assertEquals(0, stepdata_migration_utils::count_old_stepdata());
        $this->assertEquals(0, stepdata_migration_utils::migrate_all_stepdata(false));
    }
}
