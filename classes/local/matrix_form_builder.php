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

namespace qtype_matrix\local;

use coding_exception;
use HTML_QuickForm_element;
use html_writer;
use MoodleQuickForm;
use qtype_matrix\local\grading\difference;

/**
 * Helper class to build the form.
 */
class matrix_form_builder {

    /**
     * @var MoodleQuickForm
     */
    private $_form;

    public function __construct(MoodleQuickForm $form) {
        $this->_form = $form;
    }

    /**
     * @param string $name
     * @param string $label
     * @return object
     * @throws coding_exception
     */
    public function create_text(string $name, string $label = ''): object {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }
        return $this->_form->createElement('text', $name, $label);
    }

    /**
     * Create a "..." button opening a Bootstrap modal that contains an HTML editor.
     *
     * The modal markup stays inside the form (Bootstrap does not move it to <body>),
     * so the editor is submitted with the form and TinyMCE is never re-attached.
     *
     * @param string $name Name of the editor element (e.g. rows_description[0])
     * @param array $editoroptions Editor options
     * @param string $label Title of the modal
     * @return array
     * @throws coding_exception
     */
    public function create_htmlpopup(string $name, array $editoroptions, string $label = ''): array {
        $id = 'qtype_matrix_modal_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
        $titleid = $id . '_title';
        $close = get_string('closebuttontitle');

        $result = [];
        $result[] = $this->create_static(html_writer::tag('button', '...', [
            'type' => 'button',
            'class' => 'btn btn-link pbutton input-group-addon',
            'title' => $label,
            'aria-label' => $label,
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#' . $id,
        ]));
        // The focus trap is disabled (data-bs-focus="false"): TinyMCE dialogs and Moodle's
        // media/link modals are rendered outside this modal and would otherwise lose the focus.
        $result[] = $this->create_static(
            html_writer::start_div('modal fade qtype_matrix_modal', [
                'id' => $id,
                'tabindex' => '-1',
                'role' => 'dialog',
                'aria-labelledby' => $titleid,
                'aria-hidden' => 'true',
                'data-bs-focus' => 'false',
            ]) .
            html_writer::start_div('modal-dialog modal-lg modal-dialog-centered') .
            html_writer::start_div('modal-content') .
            html_writer::div(
                html_writer::tag('h5', $label, ['class' => 'modal-title', 'id' => $titleid]) .
                html_writer::tag('button', '', [
                    'type' => 'button',
                    'class' => 'btn-close',
                    'data-bs-dismiss' => 'modal',
                    'aria-label' => $close,
                ]),
                'modal-header'
            ) .
            html_writer::start_div('modal-body')
        );
        $result[] = $this->create_htmleditor($name, $editoroptions);
        $result[] = $this->create_static(
            html_writer::end_div() . // Modal-body.
            html_writer::div(
                html_writer::tag('button', $close, [
                    'type' => 'button',
                    'class' => 'btn btn-primary',
                    'data-bs-dismiss' => 'modal',
                ]),
                'modal-footer'
            ) .
            html_writer::end_div() . // Modal-content.
            html_writer::end_div() . // Modal-dialog.
            html_writer::end_div()   // Modal.
        );
        return $result;
    }

    public function create_static(string $html): object {
        $name = $this->create_name();
        return $this->_form->createElement('static', $name, null, $html);
    }

    public function create_name(): string {
        static $count = 0;
        return '__j' . $count++;
    }

    /**
     * @param string $name
     * @param string $label
     * @return object
     * @throws coding_exception
     */
    public function create_htmleditor(string $name, array $editoroptions, string $label = ''): object {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }

        return $this->_form->createElement(
            'editor',
            $name,
            $label,
            ['rows' => 10],
            $editoroptions
        );
    }

    /**
     * @param string|null $name
     * @param string|null $label
     * @param array       $elements
     * @param string      $separator
     * @param bool        $appendname
     * @return object
     * @throws coding_exception
     */
    public function create_group(?string $name = null,
        ?string $label = null,
        array $elements = [],
        string $separator = '',
        bool $appendname = true): object {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }
        return $this->_form->createElement('group', $name, $label, $elements, $separator, $appendname);
    }

    /**
     * @param string $name
     * @param string $label
     * @return object
     * @throws coding_exception
     */
    public function create_header(string $name, string $label = ''): object {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }
        return $this->_form->createElement('header', $name, $label);
    }

    /**
     * @param string $name
     * @param string $label
     * @param array  $attributes
     * @return object
     * @throws coding_exception
     */
    public function create_submit(string $name, string $label = '', array $attributes = []): object {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }
        return $this->_form->createElement('submit', $name, $label, $attributes);
    }

    /**
     * @param string $name
     * @param string $label
     * @return HTML_QuickForm_element
     * @throws coding_exception
     */
    public function add_selectyesno(string $name, string $label = ''): HTML_QuickForm_element {
        if ($label === '') {
            $shortname = explode('[', $name);
            $shortname = reset($shortname);
            $label = lang::get($shortname);
        }
        return $this->_form->addElement('advcheckbox', $name, $label);
    }

    public function add_help_button(string $elementname,
        ?string $identifier = null,
        string $component = 'qtype_matrix',
        string $linktext = '',
        bool $suppresscheck = false): void {
        if (is_null($identifier)) {
            $identifier = $elementname;
        }
        $this->_form->addHelpButton($elementname, $identifier, $component, $linktext, $suppresscheck);
    }

    public function set_default(string $name, $value): void {
        $this->_form->setDefault($name, $value);
    }

    public function insert_element_before($element, $beforename): object {
        return $this->_form->insertElementBefore($element, $beforename);
    }

    public function register_no_submit_button(string $name): void {
        $this->_form->registerNoSubmitButton($name);
    }

    public function register_hook_multiple() {
        $this->_form->hideIf('multiple', 'grademethod', 'eq', difference::get_name());
    }
}
