<?php

use core\session\manager;
use mod_quiz\quiz_settings;

define('CLI_SCRIPT', true);

try {
    $request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $marks = $request['marks'] ?? null;
    if (! preg_match('/\A[0-9a-hjkmnp-tv-z]{26}\z/i', $request['job'])
        || ! is_readable($request['xml']) || ! is_file($request['output'])
        || ! is_writable($request['output']) || $request['count'] < 1
        || ($marks !== null && count($marks) !== $request['count'])) {
        throw new InvalidArgumentException('Invalid Moodle builder input.');
    }

    require $argv[1];
    require_once $CFG->dirroot.'/course/lib.php';
    require_once $CFG->dirroot.'/course/modlib.php';
    require_once $CFG->dirroot.'/question/format/xml/format.php';
    require_once $CFG->dirroot.'/mod/quiz/locallib.php';
    require_once $CFG->dirroot.'/backup/util/includes/backup_includes.php';
    require $CFG->dirroot.'/version.php';

    if (! in_array($branch, ['311', '501'], true) || $branch !== ($request['branch'] ?? null)) {
        throw new RuntimeException('The installed Moodle branch does not match the configured quiz builder.');
    }

    $legacy = $branch === '311';
    $actor = get_admin();
    manager::set_user($actor);
    $shortname = 'qf-quiz-'.strtolower($request['job']);
    $scratch = $DB->get_record('course', ['shortname' => $shortname]);
    if ($scratch !== false && ! delete_course($scratch, false)) {
        throw new RuntimeException('Could not clean the previous builder attempt.');
    }

    $course = create_course((object) [
        'fullname' => $shortname, 'shortname' => $shortname,
        'category' => core_course_category::get_default()->id, 'visible' => 0,
    ]);
    $backup = null;
    $file = null;

    try {
        $quiz = add_moduleinfo((object) [
            'module' => $DB->get_field('modules', 'id', ['name' => 'quiz'], MUST_EXIST),
            'modulename' => 'quiz', 'name' => $request['title'], 'section' => 0,
            'visible' => 0, 'visibleoncoursepage' => 1,
            'intro' => '', 'introformat' => FORMAT_HTML, 'quizpassword' => '',
            'grade' => 0, 'sumgrades' => 0, 'questionsperpage' => 1,
            ($legacy ? 'attempts' : 'attempts_number') => 1,
            'preferredbehaviour' => 'deferredfeedback', 'grademethod' => QUIZ_GRADEHIGHEST,
            'navmethod' => QUIZ_NAVMETHOD_FREE,
        ], $course);
        $context = context_module::instance($quiz->coursemodule);
        $category = $legacy
            ? question_make_default_categories([$context])
            : question_get_default_category($context->id, true);

        $import = new qformat_xml;
        $import->setCategory($category);
        $import->setCourse($course);
        $import->setFilename($request['xml']);
        $import->setCatfromfile(false);
        $import->setContextfromfile(false);
        $import->setStoponerror(true);
        $import->set_display_progress(false);
        if (! $import->importpreprocess() || ! $import->importprocess() || count($import->questionids) !== $request['count']) {
            throw new RuntimeException('Moodle could not import all questions.');
        }

        $quizRecord = $DB->get_record('quiz', ['id' => $quiz->instance], '*', MUST_EXIST);
        foreach ($import->questionids as $index => $questionId) {
            if (quiz_add_quiz_question($questionId, $quizRecord, 0, $marks[$index] ?? null) === false) {
                throw new RuntimeException('Moodle could not add a question to the quiz.');
            }
        }
        $maximumGrade = (float) $request['maximum_grade'];
        if ($legacy) {
            quiz_update_sumgrades($quizRecord);
            $quizRecord->instance = $quizRecord->id;
            if (! quiz_set_grade($maximumGrade, $quizRecord)) {
                throw new RuntimeException('Moodle could not set the maximum quiz grade.');
            }
        } else {
            $calculator = quiz_settings::create($quizRecord->id)->get_grade_calculator();
            $calculator->recompute_quiz_sumgrades();
            $calculator->update_quiz_maximum_grade($maximumGrade);
        }

        $backup = new backup_controller(backup::TYPE_1ACTIVITY, $quiz->coursemodule, backup::FORMAT_MOODLE,
            backup::INTERACTIVE_YES, backup::MODE_GENERAL, $actor->id);
        $plan = $backup->get_plan();
        $plan->get_setting('users')->set_value(false);
        $plan->get_setting('filename')->set_value($shortname.'.mbz');
        $backup->finish_ui();
        $backup->execute_plan();
        $destination = $backup->get_results()['backup_destination'] ?? null;
        if (! $destination instanceof stored_file) {
            throw new RuntimeException('Moodle did not create the backup file.');
        }
        $file = $destination;
        if (! $file->copy_content_to($request['output'])) {
            throw new RuntimeException('Moodle did not create the backup file.');
        }
        $entries = get_file_packer('application/vnd.moodle.backup')->list_files($request['output']);
        $names = is_array($entries) ? array_column($entries, 'pathname') : [];
        if (! in_array('moodle_backup.xml', $names, true) || ! in_array('questions.xml', $names, true)) {
            throw new RuntimeException('The Moodle backup is incomplete.');
        }
    } finally {
        $file?->delete();
        $backup?->destroy();
        if (! delete_course($course, false)) {
            throw new RuntimeException('Could not remove the temporary course.');
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
