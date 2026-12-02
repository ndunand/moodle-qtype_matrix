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
use dml_exception;

/**
 *
 */
class setting {
    const COMPONENT = 'qtype_matrix';

    const SETTING_ALLOW_AUTOPASS = 'allow_autopass';

    public static function show_kprime_gui(): bool {
        global $CFG;

        return !property_exists($CFG,
                'qtype_matrix_show_non_kprime_gui') || $CFG->qtype_matrix_show_non_kprime_gui !== '0';
    }

    /**
     * @return bool
     * @throws dml_exception
     */
    public static function allow_dnd_ui(): bool {
        return self::get('allow_dnd_ui');
    }

    /**
     * @return bool
     * @throws dml_exception
     */
    public static function allow_autopass(): bool {
        return self::get(self::SETTING_ALLOW_AUTOPASS);
    }

    /**
     * @return int
     * @throws dml_exception
     */
    public static function max_rows(): int {
        $value = self::get('maxrows');
        return $value === false ? 40 : (int) $value;
    }

    /**
     * @return int
     * @throws dml_exception
     */
    public static function max_cols(): int {
        $value = self::get('maxcols');
        return $value === false ? 5 : (int) $value;
    }

    /**
     * Not sure how to type this -> should this be used outside to? did not found any class extern calls?
     *
     * @param string $name
     * @return false|mixed|object|string|int
     * @throws dml_exception
     */
    public static function get(string $name) {
        return get_config(self::COMPONENT, $name);
    }

}
