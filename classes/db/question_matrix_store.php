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

global $CFG;

require_once $CFG->dirroot . '/question/type/matrix/questiontype.php';

use dml_exception;
use qtype_matrix;
use stdClass;

class question_matrix_store {

    const COMPONENT = 'qtype_matrix';
    const TABLE_QUESTION_MATRIX = 'qtype_matrix';
    const TABLE_QUESTION_MATRIX_ROWS = 'qtype_matrix_rows';
    const TABLE_QUESTION_MATRIX_COLS = 'qtype_matrix_cols';
    const TABLE_QUESTION_MATRIX_WEIGHTS = 'qtype_matrix_weights';

    // Question.

    /**
     * This function is not strong typed false|object should not be ok.
     *
     * @param int $questionid
     * @return false|mixed|stdClass
     * @throws dml_exception
     */
    public function get_matrix_by_question_id(int $questionid) {
        global $DB;
        $result = $DB->get_record(self::TABLE_QUESTION_MATRIX, ['questionid' => $questionid]);
        if ($result) {
            $result = qtype_matrix::clean_data($result);
        }
        return $result;
    }

    /**
     * @param int $questionid
     * @return bool
     * @throws dml_exception
     */
    public function delete_question(int $questionid): bool {
        global $DB;
        if (empty($questionid)) {
            return false;
        }

        // Weights.
        $DB->delete_records_subquery(
                'qtype_matrix_weights',
                'rowid',
                'qmrid',
                'SELECT qmr.id as qmrid FROM {qtype_matrix_rows} qmr 
                INNER JOIN {qtype_matrix} qm ON qmr.matrixid = qm.id 
                WHERE qm.questionid = :qid',
                ['qid' => $questionid]);

        // Rows.
        $DB->delete_records_subquery(
                'qtype_matrix_rows',
                'matrixid',
                'qmid',
                'SELECT qm.id as qmid FROM {qtype_matrix} qm 
                WHERE qm.questionid = :qid',
                ['qid' => $questionid]);

        // Cols.
        $DB->delete_records_subquery(
                'qtype_matrix_cols',
                'matrixid',
                'qmid',
                'SELECT qm.id as qmid FROM {qtype_matrix} qm 
                WHERE qm.questionid = :qid',
                ['qid' => $questionid]);

        // The qtype_matrix record is automatically deleted by Moodle core
        return true;
    }


    public function rows_exist(int $matrixid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE_QUESTION_MATRIX_ROWS, ['matrixid' => $matrixid]);
    }

    public function cols_exist(int $matrixid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE_QUESTION_MATRIX_COLS, ['matrixid' => $matrixid]);
    }

    /**
     * @param int $matrixid
     * @return array
     * @throws dml_exception
     */
    public function get_matrix_rows_by_matrix_id(int $matrixid): array {
        global $DB;
        $result = $DB->get_records(self::TABLE_QUESTION_MATRIX_ROWS, ['matrixid' => $matrixid], 'id ASC');
        if (!$result) {
            return [];
        }
        foreach ($result as $row) {
            $row->shorttext = [
                'text' => $row->shorttext,
                'format' => FORMAT_HTML
            ];
            $row->description = [
                'text' => $row->description,
                'format' => FORMAT_HTML
            ];
            $row->feedback = [
                'text' => $row->feedback,
                'format' => FORMAT_HTML
            ];
        }

        return $result;
    }

    /**
     * cant type this function result false|object should not be ok.
     *
     * @param object $row
     * @return int the new rowid
     * @throws dml_exception
     */
    public function insert_matrix_row(object $row): int {
        global $DB;

        if (is_array($row->shorttext ?? null)) {
            $row->shorttext = $row->shorttext['text'] ?? '';
        }

        if (empty($row->shorttext)) {
            return 0;
        }

        $newid = $DB->insert_record(self::TABLE_QUESTION_MATRIX_ROWS, $row);

        if ($newid === false) {
            $newid = 0;
        }

        return $newid;
    }

    // Cols.

    /**
     * @param int $matrixid
     * @return array
     * @throws dml_exception
     */
    public function get_matrix_cols_by_matrix_id(int $matrixid): array {
        global $DB;

        $result = $DB->get_records(self::TABLE_QUESTION_MATRIX_COLS, ['matrixid' => $matrixid], 'id ASC');
        if (!$result) {
            return [];
        }

        foreach ($result as $row) {
            $row->description = [
                'text' => $row->description,
                'format' => FORMAT_HTML
            ];
        }
        return $result;
    }

    /**
     * Cant type this function result can be false|object
     *
     * @param object $col
     * @return int the new colid
     * @throws dml_exception
     */
    public function insert_matrix_col(object $col):int {
        global $DB;

        $text = $col->shorttext ?? false;
        if (empty($text)) {
            return 0;
        }

        $newid = $DB->insert_record(self::TABLE_QUESTION_MATRIX_COLS, $col);
        return $newid;
    }

    // Weights.

    /**
     * @param int $questionid
     * @return array
     * @throws dml_exception
     */
    public function get_matrix_weights_by_question_id(int $questionid): array {
        global $DB;
        $params = [
            'rowquestionid' => $questionid,
            'colquestionid' => $questionid
        ];
        $sql = 'SELECT qmw.*
                FROM {qtype_matrix_weights} qmw
                WHERE
                    rowid IN (SELECT qmr.id FROM {qtype_matrix_rows} qmr
                              INNER JOIN {qtype_matrix} qm ON qmr.matrixid = qm.id
                              WHERE qm.questionid = :rowquestionid)
                    AND
                    colid IN (SELECT qmc.id FROM {qtype_matrix_cols} qmc
                              INNER JOIN {qtype_matrix} qm ON qmc.matrixid = qm.id
                              WHERE qm.questionid = :colquestionid)
               ';
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * @param object $weight
     * @return object
     * @throws dml_exception
     */
    public function insert_matrix_weight(object $weight): object {
        global $DB;

        $data = (object) [
            'rowid' => $weight->rowid,
            'colid' => $weight->colid,
            'weight' => $weight->weight
        ];
        $newid = $DB->insert_record(self::TABLE_QUESTION_MATRIX_WEIGHTS, $data);
        $data->id = $newid;
        return $data;
    }

    /**
     * Update a matrix row.
     *
     * Used to store the final editor content after draft files
     * have been moved to the permanent file area.
     *
     * @param object $row
     * @return bool
     * @throws dml_exception
     */
    public function update_matrix_row(object $row): bool {
        global $DB;

        if (empty($row->id)) {
            return false;
        }

        return $DB->update_record(self::TABLE_QUESTION_MATRIX_ROWS, $row);
    }

    /**
     * Update a matrix column.
     *
     * Used to store the final editor content after draft files
     * have been moved to the permanent file area.
     *
     * @param object $col
     * @return bool
     * @throws dml_exception
     */
    public function update_matrix_col(object $col): bool {
        global $DB;

        if (empty($col->id)) {
            return false;
        }

        return $DB->update_record(self::TABLE_QUESTION_MATRIX_COLS, $col);
    }

    // Files.

    /**
     * File areas of qtype_matrix whose row or column no longer exists.
     *
     * The itemid of the row file areas is a row id, the itemid of the column file area a column id.
     * Such orphans can only come from questions deleted before qtype_matrix::delete_question()
     * deleted the files, or from development versions of the plugin.
     *
     * @return array List of objects {contextid, filearea, itemid, nbfiles}
     * @throws dml_exception
     */
    public function get_orphaned_file_areas(): array {
        global $DB;

        [$rowareasql, $rowareaparams] = $DB->get_in_or_equal(qtype_matrix::row_file_areas(), SQL_PARAMS_NAMED, 'rowarea');
        [$colareasql, $colareaparams] = $DB->get_in_or_equal(qtype_matrix::col_file_areas(), SQL_PARAMS_NAMED, 'colarea');

        $sql = "SELECT f.contextid, f.filearea, f.itemid,
                       SUM(CASE WHEN f.filename <> '.' THEN 1 ELSE 0 END) AS nbfiles
                  FROM {files} f
             LEFT JOIN {" . self::TABLE_QUESTION_MATRIX_ROWS . "} r ON r.id = f.itemid
             LEFT JOIN {" . self::TABLE_QUESTION_MATRIX_COLS . "} c ON c.id = f.itemid
                 WHERE f.component = :component
                   AND ((f.filearea $rowareasql AND r.id IS NULL)
                        OR (f.filearea $colareasql AND c.id IS NULL))
              GROUP BY f.contextid, f.filearea, f.itemid
              ORDER BY f.contextid, f.filearea, f.itemid";
        $params = ['component' => self::COMPONENT] + $rowareaparams + $colareaparams;

        // The rows are not unique on their first column: use a recordset.
        $areas = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $area) {
            $areas[] = (object) [
                'contextid' => (int) $area->contextid,
                'filearea' => $area->filearea,
                'itemid' => (int) $area->itemid,
                'nbfiles' => (int) $area->nbfiles,
            ];
        }
        $rs->close();
        return $areas;
    }

    /**
     * Delete the file areas of qtype_matrix whose row or column no longer exists.
     *
     * @return int Number of deleted file areas
     * @throws dml_exception
     */
    public function delete_orphaned_file_areas(): int {
        $fs = get_file_storage();
        $areas = $this->get_orphaned_file_areas();
        foreach ($areas as $area) {
            $fs->delete_area_files($area->contextid, self::COMPONENT, $area->filearea, $area->itemid);
        }
        return count($areas);
    }
}
