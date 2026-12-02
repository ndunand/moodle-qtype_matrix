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
defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/bank.php');
require_once($CFG->dirroot . '/question/type/matrix/questiontype.php');

/**
 * Provides the information to backup matrix questions
 */
class backup_qtype_matrix_plugin extends backup_qtype_plugin {

    /**
     * Returns the qtype information to attach to question element
     *
     * @return backup_plugin_element
     * @throws base_element_struct_exception
     */
    protected function define_question_plugin_structure(): backup_plugin_element {
        $qtypeobj = question_bank::get_qtype($this->pluginname);
        // Define the virtual plugin element with the condition to fulfill.
        $plugin = $this->get_plugin_element(null, '../../qtype', 'matrix');
        // Create one standard named plugin element (the visible container).
        $name = $this->get_recommended_name();
        $pluginwrapper = new backup_nested_element($name);
        // Connect the visible container ASAP.
        $plugin->add_child($pluginwrapper);

        // Now create the qtype own structures.
        $extrafields = $qtypeobj->extra_question_fields();
        $extrafieldstable = array_shift($extrafields);
        $matrix = new backup_nested_element('matrix', ['id'], $extrafields);

        $matrixcols = new backup_nested_element('cols');
        $matrixcol = new backup_nested_element('col', ['id'], ['shorttext', 'description']);

        $matrixrows = new backup_nested_element('rows');
        $matrixrow = new backup_nested_element('row', ['id'], ['shorttext', 'description', 'feedback', 'autopass']);

        $matrixweights = new backup_nested_element('weights');
        $matrixweight = new backup_nested_element('weight', ['id'], ['rowid', 'colid', 'weight']);

        // Now the own qtype tree.
        $pluginwrapper->add_child($matrix);

        $matrix->add_child($matrixcols);
        $matrixcols->add_child($matrixcol);

        $matrix->add_child($matrixrows);
        $matrixrows->add_child($matrixrow);

        $matrix->add_child($matrixweights);
        $matrixweights->add_child($matrixweight);

        // Set source to populate the data.
        $matrix->set_source_table($extrafieldstable, [$qtypeobj->questionid_column_name() => backup::VAR_PARENTID]);
        $matrixcol->set_source_table('qtype_matrix_cols', ['matrixid' => backup::VAR_PARENTID]);
        $matrixrow->set_source_table('qtype_matrix_rows', ['matrixid' => backup::VAR_PARENTID]);

        $sql = 'SELECT w.* FROM {qtype_matrix_weights} w,' .
            ' {qtype_matrix_cols} c,' .
            ' {qtype_matrix_rows} r,' .
            ' {qtype_matrix} m WHERE m.id=:matrixid AND w.rowid=r.id AND w.colid=c.id AND c.matrixid=m.id AND r.matrixid=m.id';
        $matrixweight->set_source_sql($sql, ['matrixid' => backup::VAR_PARENTID]);
        // Don't need to annotate ids nor files: the files are declared by get_qtype_fileareas().
        return $plugin;
    }

    /**
     * Returns one array with filearea => mappingname elements for the qtype.
     *
     * Used both in backup and restore: the itemid of the files is the row/col id,
     * remapped on restore with the mappings set by restore_qtype_matrix_plugin::process_dim()
     * (restore_qtype_matrix_plugin::MAPPING_ROWS / MAPPING_COLS, kept as literals here so that
     * the backup does not depend on the restore class).
     *
     * @return array
     */
    public static function get_qtype_fileareas(): array {
        return [
            qtype_matrix::FILEAREA_ROW_SHORTTEXT => 'qtype_matrix_rows',
            qtype_matrix::FILEAREA_ROW_DESCRIPTION => 'qtype_matrix_rows',
            qtype_matrix::FILEAREA_ROW_FEEDBACK => 'qtype_matrix_rows',
            qtype_matrix::FILEAREA_COL_DESCRIPTION => 'qtype_matrix_cols',
        ];
    }
}
