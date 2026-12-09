<?php
/**
 * Author: Daniel Poggenpohl
 * Date: 06.01.2026
 */

namespace qtype_matrix\db;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once $CFG->dirroot . '/question/type/matrix/question.php';

use core\exception\moodle_exception;
use qtype_matrix_question;

class stepdata_migration_utils {

    const ERRORCODE_BADDATA = 'attemptdatamigration_baddata';

    public static function extract_row_id(string $stepdataname):int {
        $ismultiple = str_contains($stepdataname, '_');
        if (!str_contains($stepdataname, 'cell')) {
            return 0;
        }
        $nocellname = str_replace('cell', '', $stepdataname);
        if ($nocellname === '') {
            return 0;
        }
        $rowid = $ismultiple ? preg_replace('/_.*$/', '', $nocellname) : $nocellname;
        if (!preg_match('/^\d{1,}$/', $rowid)) {
            return 0;
        }
        return $rowid;
    }

    public static function extract_col_id(string $stepdataname, string $stepdatavalue):int {
        $ismultiple = str_contains($stepdataname, '_');
        if (!str_contains($stepdataname, 'cell')) {
            return 0;
        }
        $nocellname = str_replace('cell', '', $stepdataname);
        $colid = $ismultiple ? preg_replace('/^.*_/', '', $nocellname) : $stepdatavalue;
        if ($nocellname === '' || $colid === '') {
            return 0;
        }
        if (!preg_match('/^\d{1,}$/', $colid)) {
            return 0;
        }
        return $colid;
    }

    public static function to_new_name(
        string $oldstepdataname,
        string $oldstepdatavalue,
        array $attemptorder,
        array $colids
    ):string {
        $oldrowid = stepdata_migration_utils::extract_row_id($oldstepdataname);
        $oldcolid = stepdata_migration_utils::extract_col_id($oldstepdataname, $oldstepdatavalue);
        if (!$attemptorder || !$oldrowid || !$oldcolid || !$colids) {
            throw new moodle_exception(self::ERRORCODE_BADDATA, 'qtype_matrix');
        }
        $newrowindex = array_search($oldrowid, $attemptorder);
        $newcolindex = array_search($oldcolid, $colids);
        if ($newcolindex === false || $newrowindex === false) {
            throw new moodle_exception(self::ERRORCODE_BADDATA, 'qtype_matrix');
        }
        return qtype_matrix_question::responsekey($newrowindex, $newcolindex);
    }

    public static function stepdata_sql(int $minqid, int $maxqid, string $stepdatanamelike): string {
        $operator = str_contains($stepdatanamelike, '%') ? 'LIKE' : '=';
         return "SELECT qasd.id as stepdataid, q.id as questionid, qa.id as attemptid, qas.id as stepid, qasd.name, qasd.value
                FROM {question} q
                JOIN {question_attempts} qa ON qa.questionid = q.id
                JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                JOIN {question_attempt_step_data} qasd ON qasd.attemptstepid = qas.id
                WHERE qasd.name ".$operator." '" . $stepdatanamelike . "'
                AND q.qtype = 'matrix'
                AND q.id BETWEEN ".$minqid." AND ".$maxqid." 
                ORDER BY qasd.id
            ";
    }

    public static function extract_matrixinfos(array $questionids):array {
        global $DB;

        $matrixinfos = [];

        [$qinsql, $qidparams] = $DB->get_in_or_equal($questionids);
        // Leave out matrix questions with broken data (missing col records)
        $colssql = "
                SELECT qmc.id as colid, qm.id as matrixid, q.id as questionid
                FROM {question} q
                LEFT JOIN {qtype_matrix} qm ON qm.questionid = q.id
                LEFT JOIN {qtype_matrix_cols} qmc ON qmc.matrixid = qm.id
                WHERE q.id " . $qinsql . "
                AND qmc.id IS NOT NULL and qm.id IS NOT NULL
            ";
        $matrixcols = $DB->get_recordset_sql($colssql, $qidparams);

        // First collect metadata for question attempt step data (matrix data, column data, attempt row order).
        foreach ($matrixcols as $matrixcol) {
            if (!$matrixcol->matrixid || !$matrixcol->colid) {
                // broken question (no matrix or no col records)
                continue;
            }
            if (!isset($matrixinfos[$matrixcol->questionid])) {
                $matrixinfos[$matrixcol->questionid] = [];
            }
            if (!isset($matrixinfos[$matrixcol->questionid]['matrixid'])) {
                $matrixinfos[$matrixcol->questionid]['matrixid'] = $matrixcol->matrixid;
            }
            if (!isset($matrixinfos[$matrixcol->questionid]['cols'])) {
                $matrixinfos[$matrixcol->questionid]['cols'] = [];
            }
            $matrixinfos[$matrixcol->questionid]['cols'][] = $matrixcol->colid;
        }
        $matrixcols->close();

        // Collect info about attempt row order.
        $minqid = min($questionids);
        $maxqid = max($questionids);
        $orderstepdatasql = stepdata_migration_utils::stepdata_sql($minqid, $maxqid, '_order');
        $orderdatars = $DB->get_recordset_sql($orderstepdatasql);
        foreach ($orderdatars as $orderdata) {
            if (!$orderdata->questionid || !isset($matrixinfos[$orderdata->questionid])) {
                continue;
            }
            if (!isset($matrixinfos[$orderdata->questionid]['attemptroworder'])) {
                $matrixinfos[$orderdata->questionid]['attemptroworder'] = [];
            }
            $matrixinfos[$orderdata->questionid]['attemptroworder'][$orderdata->attemptid] = explode(',', $orderdata->value);
        }
        $orderdatars->close();
        return $matrixinfos;
    }

    /**
     * Migrates the old cell based step data (cellX / cellX_Y) of the given questions to the new
     * row/column index based format (rowIcolJ).
     *
     * @param array $matrixinfos Metadata as returned by extract_matrixinfos().
     * @param array $questionids Ids of the questions to migrate.
     * @return int Number of migrated step data records.
     */
    public static function migrate_stepdata(array &$matrixinfos, array $questionids): int {
        global $DB;
        $minqid = min($questionids);
        $maxqid = max($questionids);
        $cellstepdatasql = self::stepdata_sql($minqid, $maxqid, 'cell%');

        // Lower update chunks lead to lower times for the update query.
        // This seems to be caused by using lots of CASE statements.
        $celldataupdatechunksize = 100;
        $celldatars = $DB->get_recordset_sql($cellstepdatasql);
        $nrmigrated = 0;
        $celldataids = [];
        $sqlnamecase = '';
        foreach ($celldatars as $celldata) {
            if (!$celldata->questionid || !isset($matrixinfos[$celldata->questionid])) {
                continue;
            }
            if (!isset($matrixinfos[$celldata->questionid]['attemptroworder'])) {
                continue;
            }
            if (!$celldata->attemptid || !isset($matrixinfos[$celldata->questionid]['attemptroworder'][$celldata->attemptid])) {
                continue;
            }
            try {
                $newname = stepdata_migration_utils::to_new_name(
                    $celldata->name,
                    $celldata->value,
                    $matrixinfos[$celldata->questionid]['attemptroworder'][$celldata->attemptid],
                    $matrixinfos[$celldata->questionid]['cols']
                );
            } catch (moodle_exception $e) {
                if ($e->errorcode == stepdata_migration_utils::ERRORCODE_BADDATA) {
                    // Step data and matrix data probably doesn't match anymore
                    continue;
                } else {
                    throw $e;
                }
            }
            $sqlnamecase .= ' WHEN id = '.$celldata->stepdataid . " THEN '".$newname."'";
            $celldataids[] = $celldata->stepdataid;
            if (count($celldataids) == $celldataupdatechunksize) {
                $nrmigrated += self::flush_stepdata_updates($celldataids, $sqlnamecase);
                $celldataids = [];
                $sqlnamecase = '';
            }
        }
        $celldatars->close();
        unset($celldatars);
        // Write the last, partially filled chunk (see issue #156).
        if ($celldataids) {
            $nrmigrated += self::flush_stepdata_updates($celldataids, $sqlnamecase);
        }
        return $nrmigrated;
    }

    /**
     * Writes one chunk of renamed step data with a single UPDATE query to speed up migration.
     *
     * @param array $celldataids Ids of the step data records to update.
     * @param string $sqlnamecase The WHEN ... THEN ... clauses mapping each id to its new name.
     * @return int Number of updated records.
     */
    private static function flush_stepdata_updates(array $celldataids, string $sqlnamecase): int {
        global $DB;
        [$insql, $celldataparams] = $DB->get_in_or_equal($celldataids);
        $updatesql = 'UPDATE {question_attempt_step_data}'
            . ' SET name = CASE' . $sqlnamecase . ' END'
            . ", value = '1'"
            . ' WHERE id ' . $insql;
        $DB->execute($updatesql, $celldataparams);
        return count($celldataids);
    }

    /**
     * Counts the step data records of matrix questions still using the old cell based format.
     *
     * @return int
     */
    public static function count_old_stepdata(): int {
        global $DB;
        $sql = "SELECT COUNT(qasd.id)
                  FROM {question} q
                  JOIN {question_attempts} qa ON qa.questionid = q.id
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                  JOIN {question_attempt_step_data} qasd ON qasd.attemptstepid = qas.id
                 WHERE q.qtype = :qtype
                   AND " . $DB->sql_like('qasd.name', ':name');
        return $DB->count_records_sql($sql, ['qtype' => 'matrix', 'name' => 'cell%']);
    }

    /**
     * Migrates the old cell based step data of all matrix questions, in batches of questions.
     *
     * Idempotent: only step data still named cell% is touched.
     *
     * @param bool $showprogress Whether to display a progress bar (upgrade context).
     * @return int Number of migrated step data records.
     */
    public static function migrate_all_stepdata(bool $showprogress = true): int {
        global $DB;
        $total = $DB->count_records('question', ['qtype' => 'matrix']);
        if (!$total) {
            return 0;
        }
        \core_php_time_limit::raise();
        // Ensure we have a base memory limit with which to work.
        // This should at least amount to 2GB RAM for this process.
        raise_memory_limit(MEMORY_HUGE);
        $now = time();
        // Batch size for processing questions when updating question attempt step data.
        // The given batch size led to 1.4 GB of the process being matrixinfos.
        // This was deemed okay because the recordsets do not take much memory.
        $questionbatchsize = 25000;
        $pbar = $showprogress ? new \progress_bar('upgrade_qtype_matrix_stepdata_to_row', 500, true) : null;
        $nrmigrated = 0;
        $offset = 0;
        while ($offset < $total) {
            $pbar?->update($offset, $total, "Updating attempt data for qtype_matrix questions - $offset/$total questions.");
            $questionids = array_keys($DB->get_records(
                'question', ['qtype' => 'matrix'], 'id ASC', 'id', $offset, $questionbatchsize
            ));
            $offset += $questionbatchsize;
            if (!$questionids) {
                break;
            }
            $matrixinfos = self::extract_matrixinfos($questionids);
            // Now migrate the cell stepdata for the question batch (also done in batches).
            $nrmigrated += self::migrate_stepdata($matrixinfos, $questionids);
            // Necessary to prevent out of memory errors because PHP didn't garbage collect early enough.
            unset($matrixinfos);
            gc_collect_cycles();
            gc_mem_caches();
        }
        $pbar?->update($total, $total, 'Done. Seconds: ' . (time() - $now));
        return $nrmigrated;
    }
}
