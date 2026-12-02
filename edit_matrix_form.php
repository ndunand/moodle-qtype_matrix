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

use qtype_matrix\local\grading\difference;
use qtype_matrix\local\lang;
use qtype_matrix\local\matrix_form_builder;
use qtype_matrix\local\setting;

defined('MOODLE_INTERNAL') || die;

global $CFG;

/**
 * The question type class for the matrix question type.
 *
 */
require_once $CFG->dirroot . '/question/type/edit_question_form.php';
require_once $CFG->dirroot . '/question/type/matrix/question.php';
require_once $CFG->dirroot . '/question/type/matrix/questiontype.php';

/**
 * matrix editing form definition. For information about the Moodle forms library,
 * which is based on the HTML Quickform PEAR library
 *
 * @see http://docs.moodle.org/en/Development:lib/formslib.php
 */
class qtype_matrix_edit_form extends question_edit_form {

    /**
     * The matrix section is inserted before this element: the "Save changes and continue editing"
     * group, added unconditionally by question_edit_form::definition() just before the buttons.
     * So the matrix comes after the tags and the custom fields, and always above the buttons.
     */
    const MATRIX_ANCHOR = 'updatebuttonar';

    const PARAM_COLS = 'cols_shorttext';
    const DEFAULT_COLS = 2;
    const PARAM_ADD_COLUMNS = 'add_cols';
    const PARAM_ROWS = 'rows_shorttext';
    const DEFAULT_ROWS = 4;
    const PARAM_ADD_ROWS = 'add_rows';
    const PARAM_GRADE_METHOD = 'grademethod';
    const PARAM_MULTIPLE = 'multiple';
    const PARAM_USE_DND_UI = 'usedndui';
    const PARAM_SHUFFLE_ANSERS = 'shuffleanswers';

    /**
     *
     * @var matrix_form_builder
     */
    private $builder = null;

    public function qtype(): string {
        return 'matrix';
    }

    /**
     * @param $mform MoodleQuickForm should be MoodleQuickForm but cant type it due the parent function not implementing it.
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     */
    public function definition_inner($mform): void {
        $this->builder = new matrix_form_builder($mform);
        $builder = $this->builder;

        $this->question->options = $this->question->options ?? (object) [];

        $this->add_multiple();
        $this->add_grading();

        if (setting::allow_dnd_ui()) {
            $builder->add_selectyesno(self::PARAM_USE_DND_UI, lang::use_dnd_ui());
            $builder->set_default(self::PARAM_USE_DND_UI, qtype_matrix::DEFAULT_USEDNDUI);
        }

        $mform->addElement('advcheckbox', self::PARAM_SHUFFLE_ANSERS, lang::shuffle_answers(), null, null, [0,
            1]);
        $builder->add_help_button(self::PARAM_SHUFFLE_ANSERS);
        $builder->set_default(self::PARAM_SHUFFLE_ANSERS, qtype_matrix::DEFAULT_SHUFFLEANSWERS);
    }

    /**
     * @return void
     * @throws coding_exception
     */
    public function add_multiple(): void {
        // Multiple allowed.
        $builder = $this->builder;

        if (setting::show_kprime_gui()) {
            $builder->add_selectyesno(self::PARAM_MULTIPLE, lang::multiple_allowed());
            $builder->set_default(self::PARAM_MULTIPLE, qtype_matrix::DEFAULT_MULTIPLE);
            $builder->register_hook_multiple();
        } else {
            $this->_form->addElement('hidden', self::PARAM_MULTIPLE, qtype_matrix::DEFAULT_MULTIPLE);
            $this->_form->setType(self::PARAM_MULTIPLE, PARAM_BOOL);
        }
    }

    /**
     * @return void
     * @throws coding_exception
     */
    public function add_grading(): void {
        $builder = $this->builder;

        // Grading method.
        $defaultgrading = qtype_matrix::default_grading();
        $defaultgradingname = $defaultgrading->get_name();
        $gradings = qtype_matrix::gradings();

        $radioarray = [];

        foreach ($gradings as $grading) {
            $radioarray[] = &$this->_form->createElement('radio',
                self::PARAM_GRADE_METHOD,
                '',
                $grading->get_title(),
                $grading->get_name(),
                '');
        }

        $this->_form->addGroup($radioarray, self::PARAM_GRADE_METHOD, lang::grade_method(), [
            '<br>'], false);
        $this->_form->setDefault(self::PARAM_GRADE_METHOD, $defaultgradingname);
        $builder->add_help_button(self::PARAM_GRADE_METHOD);
    }

    /**
     * Override if you need to setup the form depending on current values.
     * This method is called after definition(), data submission and set_data().
     * All form setup that is dependent on form values should go in here.
     *
     * @return void
     * @throws coding_exception
     */
    public function definition_after_data(): void {
        // Custom fields of the question (qbank_customfields) are finalised by the core form.
        parent::definition_after_data();
        $this->add_matrix();
    }

    /**
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     */
    public function add_matrix(): void {
        $builder = $this->builder;

        $colscount = $this->nr_dims_to_display('col');
        $rowscount = $this->nr_dims_to_display('row');

        $multiple = $this->param_multiple();

        $matrix = [];
        $html = '<table class="quedit matrix"><thead><tr>';
        $html .= '<th></th>';
        $matrix[] = $builder->create_static($html);
        for ($colindex = 0; $colindex < $colscount; $colindex++) {
            $matrix[] = $builder->create_static('<th>');
            $matrix[] = $builder->create_static('<div class="input-group">');
            $matrix[] = $builder->create_text("cols_shorttext[$colindex]", false);

            $popup = $builder->create_htmlpopup(
                "cols_description[$colindex]",
                $this->editoroptions,
                lang::col_description_title()
            );
            $matrix = array_merge($matrix, $popup);

            $matrix[] = $builder->create_static('</div>');
            $matrix[] = $builder->create_static('</th>');
        }

        $matrix[] = $builder->create_static('<th>');
        $matrix[] = $builder->create_static(lang::row_feedback());
        $matrix[] = $builder->create_static('</th>');

        if ($this->display_autopass_ui()) {
            $matrix[] = $builder->create_static('<th>');
            $matrix[] = $builder->create_static(lang::editform_columnheader_autopass());
            $matrix[] = $builder->create_static('</th>');
        }
        $matrix[] = $builder->create_static('<th>');

        if (setting::show_kprime_gui()) {
            if ($colscount < setting::max_cols()) {
                $matrix[] = $builder->create_submit(self::PARAM_ADD_COLUMNS, '+', ['class' => 'button-add']);
            } else {
                $matrix[] = $this->_form->createElement(
                    'static',
                    'colslimitreached',
                    '',
                    html_writer::tag('span', get_string('colslimitreached', 'qtype_matrix'), ['class' => 'fw-bold'])
                );
            }

            $builder->register_no_submit_button(self::PARAM_ADD_COLUMNS);
        }

        $matrix[] = $builder->create_static('</th>');
        $matrix[] = $builder->create_static('</tr></thead><tbody>');

        for ($rowindex = 0; $rowindex < $rowscount; $rowindex++) {
            $matrix[] = $builder->create_static('<tr>');
            $matrix[] = $builder->create_static('<td>');

            $matrix[] = $builder->create_static('<div class="input-group">');

            $matrix[] = $builder->create_htmleditor("rows_shorttext[$rowindex]", $this->editoroptions, false);
            $questionpopup = $builder->create_htmlpopup(
                "rows_description[$rowindex]",
                $this->editoroptions,
                lang::row_description_title()
            );
            $matrix = array_merge($matrix, $questionpopup);

            $matrix[] = $builder->create_static('</div>');
            $matrix[] = $builder->create_static('</td>');

            for ($colindex = 0; $colindex < $colscount; $colindex++) {
                $matrix[] = $builder->create_static('<td>');
                $fieldname = qtype_matrix_question::formfield_name($rowindex, $colindex, $multiple);
                if ($multiple) {
                    $cellcontent = $this->_form->createElement('checkbox', $fieldname, 'label');
                } else {
                    $cellcontent = $this->_form->createElement('radio', $fieldname, '', '', $colindex);
                }

                $cellcontent = $cellcontent ? : $builder->create_static('');
                $matrix[] = $cellcontent;
                $matrix[] = $builder->create_static('</td>');
            }

            $matrix[] = $builder->create_static('<td class="feedback">');

            $feedbackpopup = $builder->create_htmlpopup(
                "rows_feedback[$rowindex]",
                $this->editoroptions,
                lang::row_feedback_title()
            );
            $matrix = array_merge($matrix, $feedbackpopup);

            $matrix[] = $builder->create_static('</td>');

            $autopassrowinputname = "rows_autopass[$rowindex]";
            if ($this->display_autopass_ui()) {
                $matrix[] = $builder->create_static('<td>');
                $matrix[] = $this->_form->createElement('checkbox', $autopassrowinputname, '');
                $matrix[] = $builder->create_static('</td>');
            }

            // Empty cell for the implicit column below the "add column" button
            $matrix[] = $builder->create_static('<td></td>');

            $matrix[] = $builder->create_static('</tr>');
            // Always provide a value for the row autopass, even if we don't or can't use it.
            if (!$this->display_autopass_ui()) {
                $this->_form->addElement('hidden', $autopassrowinputname, '0');
            }
        }

        $matrix[] = $builder->create_static('<tr>');
        $matrix[] = $builder->create_static('<td>');

        if (setting::show_kprime_gui()) {
            if ($rowscount < setting::max_rows()) {
                $matrix[] = $builder->create_submit(self::PARAM_ADD_ROWS, '+', ['class' => 'button-add']);
            } else {
                $matrix[] = $this->_form->createElement(
                    'static',
                    'rowslimitreached',
                    '',
                    html_writer::tag('span', get_string('rowslimitreached', 'qtype_matrix'), ['class' => 'fw-bold'])
                );
            }

            $builder->register_no_submit_button(self::PARAM_ADD_ROWS);
        }

        $matrix[] = $builder->create_static('</td>');
        for ($colindex = 0; $colindex < $colscount; $colindex++) {
            $matrix[] = $builder->create_static('<td>');
            $matrix[] = $builder->create_static('</td>');
        }
        $matrix[] = $builder->create_static('</tr>');
        $matrix[] = $builder->create_static('</tbody></table>');

        $matrixheader = $builder->create_header('matrixheader');
        $matrixgroup = $builder->create_group('matrix', null, $matrix, '', false);

        $refreshbutton = $builder->create_submit('refresh_matrix');
        $builder->register_no_submit_button('refresh_matrix');
        // The matrix depends on the submitted data, so it is built here, after the core form has added
        // everything (tags, custom fields, buttons): insert it just above the buttons.
        if ($this->_form->elementExists(self::MATRIX_ANCHOR)) {
            $builder->insert_element_before($matrixheader, self::MATRIX_ANCHOR);
            $builder->insert_element_before($refreshbutton, self::MATRIX_ANCHOR);
            $builder->insert_element_before($matrixgroup, self::MATRIX_ANCHOR);
        } else {
            // Should not happen with question_edit_form: keep the matrix in the form anyway.
            $this->_form->addElement($matrixheader);
            $this->_form->addElement($refreshbutton);
            $this->_form->addElement($matrixgroup);
        }

        if ($colscount > 1 && (empty($this->question->id) || empty($this->question->options->rows))) {
            $builder->set_default('cols_shorttext[0]', lang::true_());
            $builder->set_default('cols_shorttext[1]', lang::false_());
        }
        $this->_form->setExpanded('matrixheader');
    }

    protected function nr_dims_to_display(string $type): int {
        switch ($type) {
            case 'row':
                $currentparamname = self::PARAM_ROWS;
                $newdimparamname = self::PARAM_ADD_ROWS;
                $fallbackvalue = self::DEFAULT_ROWS;
                $lastversiondims = $this->question->options->rows ?? [];
                break;

            case 'col':
                $currentparamname = self::PARAM_COLS;
                $newdimparamname = self::PARAM_ADD_COLUMNS;
                $fallbackvalue = self::DEFAULT_COLS;
                $lastversiondims = $this->question->options->cols ?? [];
                break;

            default:
                throw new coding_exception('Invalid matrix dimension type.');
        }

        // This method is called from definition_after_data(), BEFORE the matrix
        // elements are created: exportValues() cannot return them yet.
        // We therefore read the raw submitted values. rows_shorttext is an editor
        // (rows_shorttext[i][text|format|itemid]) and cols_shorttext a plain text field:
        // in both cases, one array entry per row/column slot displayed in the submitted form.
        // We count every slot (even empty ones) so that no index is dropped.
        $currentdims = $this->_form->getSubmitValue($currentparamname);
        $nrcurrentdims = is_array($currentdims) ? count($currentdims) : 0;

        $nrmatrixdims = $fallbackvalue;
        $nrlastversiondims = count($lastversiondims ?? []);

        if ($nrcurrentdims) {
            $nrmatrixdims = $nrcurrentdims;
        } else if ($nrlastversiondims) {
            $nrmatrixdims = $nrlastversiondims;
        }

        $nrmatrixdims += (int) optional_param($newdimparamname, false, PARAM_BOOL);

        return $nrmatrixdims;
    }

    /**
     * Cant type this function -> to many types used. why is the name returned here?
     *
     * @return array|string|string[] The grade method parameter
     */
    protected function param_grade_method() {
        $data = $this->_form->exportValues();
        return $data[self::PARAM_GRADE_METHOD] ?? qtype_matrix::default_grading()->get_name();
    }

    /**
     * Cant type this function -> to many types used.
     *
     * @return mixed Whether the question allows multiple answers
     */
    protected function param_multiple() {
        $data = $this->_form->exportValues();
        if ($this->param_grade_method() == difference::get_name()) {
            $data[self::PARAM_MULTIPLE] = false;
        }
        return $data[self::PARAM_MULTIPLE] ?? qtype_matrix::DEFAULT_MULTIPLE;
    }

    /**
     * Only display the autopass UI for already saved questions
     * (i.e. questions where we would save a second version).
     * Automatically passing the first version would not be sensible.
     * @return bool
     * @throws dml_exception
     */
    private function display_autopass_ui():bool {
        return setting::allow_autopass() && (!empty($this->question->id)) && (!$this->question->beingcopied);
    }

    /**
     *
     * @param $question object
     * @return void
     */
    public function set_data($question): void {
        $isnew = empty($question->id);

        if (!$isnew) {
            $options = $question->options;

            $question->rows_shorttext = [];
            $question->rows_description = [];
            $question->rows_feedback = [];
            $question->rows_autopass = [];

            $rowindex = 0;

            foreach ($options->rows as $rowid => $row) {
                // Also when the question is being copied: the files of the original are copied
                // into the draft area and saved for the new row by save_question_options().
                $itemid = (int) $rowid;

                $question->rows_shorttext[] = $this->prepare_editor(
                    'rows_shorttext',
                    $rowindex,
                    $itemid,
                    qtype_matrix::FILEAREA_ROW_SHORTTEXT,
                    $row->shorttext
                );

                $question->rows_description[] = $this->prepare_editor(
                    'rows_description',
                    $rowindex,
                    $itemid,
                    qtype_matrix::FILEAREA_ROW_DESCRIPTION,
                    $row->description
                );

                $question->rows_feedback[] = $this->prepare_editor(
                    'rows_feedback',
                    $rowindex,
                    $itemid,
                    qtype_matrix::FILEAREA_ROW_FEEDBACK,
                    $row->feedback
                );

                if (!$question->beingcopied) {
                    $question->rows_autopass[] = $row->autopass;
                }

                $rowindex++;
            }

            $question->cols_shorttext = [];
            $question->cols_description = [];

            $colindex = 0;

            foreach ($options->cols as $colid => $col) {
                // Also when the question is being copied: the files of the original are copied
                // into the draft area and saved for the new col by save_question_options().
                $itemid = (int) $colid;

                $question->cols_shorttext[] = $col->shorttext;

                $question->cols_description[] = $this->prepare_editor(
                    'cols_description',
                    $colindex,
                    $itemid,
                    qtype_matrix::FILEAREA_COL_DESCRIPTION,
                    $col->description
                );

                $colindex++;
            }

            foreach (array_keys($options->rows) as $rowindex => $rowid) {
                foreach (array_keys($options->cols) as $colindex => $colid) {
                    if ($options->weights[$rowid][$colid] > 0) {
                        $fieldname = qtype_matrix_question::formfield_name(
                            $rowindex,
                            $colindex,
                            $options->multiple
                        );

                        $question->{$fieldname} = $options->multiple ? true : $colindex;

                        if (!$options->multiple) {
                            break;
                        }
                    }
                }
            }
        }

        parent::set_data($question);
    }

    /**
     *
     * @param $fromform
     * @param $files
     * @return mixed
     * @throws coding_exception
     */
    public function validation($fromform, $files): array {
        $errors = parent::validation($fromform, $files);
        if (setting::show_kprime_gui()) {
            if ($this->col_count($fromform) < 2) {
                $errors['refresh_matrix'] = lang::must_define_1_by_1();
            }
            if ($this->row_count($fromform) == 0) {
                $errors['refresh_matrix'] = lang::must_define_1_by_1();
            }
        } else {
            if ($this->col_count($fromform) != 2) {
                $errors['refresh_matrix'] = lang::must_define_1_by_1();
            }
            if ($this->row_count($fromform) != 4) {
                $errors['refresh_matrix'] = lang::must_define_1_by_1();
            }
        }
        $grading = qtype_matrix::grading($fromform[self::PARAM_GRADE_METHOD]);
        $gradingerrors = $grading->validation($fromform);
        return array_merge($errors, $gradingerrors);
    }

    protected function col_count(array $data): int {
        return count(array_filter($data['cols_shorttext']));
    }

    protected function row_count(array $data): int {
        return count(array_filter($data['rows_shorttext'], static function($row): bool {
            return is_array($row) && !html_is_blank($row['text'] ?? '');
        }));
    }

    /**
     * Prepare the data of an editor element of the matrix for set_data().
     *
     * @param string $basename Name of the editor array (e.g. rows_shorttext)
     * @param int $index Index of the row/column in the form
     * @param int|null $itemid Permanent filearea itemid (row/col id), null if none
     * @param string $filearea Permanent filearea name
     * @param array $data Stored editor data ['text' => ..., 'format' => ...]
     * @return array Editor value ['text', 'format', 'itemid']
     */
    private function prepare_editor(
        string $basename,
        int $index,
        ?int $itemid,
        string $filearea,
        array $data
    ): array {
        // Reuse the draft area of the submitted form if any (e.g. after a click on "+"),
        // otherwise file_prepare_draft_area() creates a new one and copies the stored files.
        $draftitemid = $this->get_submitted_draft_itemid($basename, $index);

        $text = file_prepare_draft_area(
            $draftitemid,
            $this->context->id,
            'qtype_matrix',
            $filearea,
            $itemid,
            $this->fileoptions,
            $data['text'] ?? ''
        );

        return [
            'text' => $text,
            'format' => $data['format'] ?? FORMAT_HTML,
            'itemid' => $draftitemid,
        ];
    }

    /**
     * Get the draft itemid submitted for an editor that is part of an array of editors.
     *
     * file_get_submitted_draft_itemid() cannot be used here: it looks for
     * $_REQUEST['rows_shorttext[0]'], whereas PHP parses that field name into
     * $_REQUEST['rows_shorttext'][0]['itemid']. It therefore always returned 0.
     *
     * @param string $basename Name of the editor array (e.g. rows_shorttext)
     * @param int $index Index of the editor in the array
     * @return int The submitted draft itemid, 0 if none
     */
    private function get_submitted_draft_itemid(string $basename, int $index): int {
        $submitted = $this->_form->getSubmitValue($basename);

        if (!is_array($submitted) || !is_array($submitted[$index] ?? null)) {
            return 0;
        }

        return (int) clean_param($submitted[$index]['itemid'] ?? 0, PARAM_INT);
    }
}