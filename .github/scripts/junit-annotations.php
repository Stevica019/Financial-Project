<?php

// Turns failed tests in a PHPUnit JUnit report into GitHub Actions error annotations,
// so failures appear on the run and pull request pages without opening the job log.
// Usage: php junit-annotations.php path/to/junit.xml

$report = $argv[1] ?? 'junit.xml';
if (! is_file($report)) {
    fwrite(STDERR, "No JUnit report at {$report}; the tests did not get far enough to write one.\n");
    exit(0);
}

$data = fn (string $text): string => str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $text);
$property = fn (string $text): string => str_replace([':', ','], ['%3A', '%2C'], $data($text));
$workspace = rtrim((string) getenv('GITHUB_WORKSPACE'), '/').'/';

$failed = [];
foreach (simplexml_load_file($report)->xpath('//testcase[failure or error]') as $case) {
    $problem = count($case->failure) ? $case->failure : $case->error;
    $name = $case['class'].'::'.$case['name'];
    $failed[] = $name;
    // GitHub shows at most 10 error annotations per step; keep one for the summary.
    if (count($failed) <= 9) {
        $file = str_replace($workspace, '', (string) $case['file']);
        $message = mb_substr(trim((string) $problem), 0, 6000);
        echo "::error file={$property($file)},line={$case['line']},title={$property($name)}::{$data($message)}\n";
    }
}

if ($failed !== []) {
    echo '::error title='.$property('Failed tests ('.count($failed).')').'::'.$data(implode("\n", $failed))."\n";
}
