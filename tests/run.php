<?php

/**
 * Command line runner.
 *   php tests/run.php          run every test
 *   php tests/run.php --list   list the tests
 *   php tests/run.php <id>...  run only these tests
 */

declare(strict_types=1);

use Mitalteli\Webtrees\Module\SharedNoteStories\SelfTests;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

foreach (['StoryNote', 'HtmlToMarkdown', 'RecordGateway', 'FakeGateway', 'StoryService', 'SelfTests'] as $class) {
    require __DIR__ . '/../src/' . $class . '.php';
}

$arguments = array_slice($argv, 1);

if ($arguments === ['--list']) {
    foreach (SelfTests::all() as $id => $description) {
        printf("%-14s %s\n", $id, $description);
    }
    exit(0);
}

$failed = 0;
$ids    = $arguments === [] ? array_keys(SelfTests::all()) : $arguments;

foreach ($ids as $id) {
    $problems = SelfTests::run($id);
    $failed   += $problems === [] ? 0 : 1;
    echo ($problems === [] ? 'PASS ' : 'FAIL ') . $id . "\n";

    foreach ($problems as $problem) {
        echo '     ' . $problem . "\n";
    }
}

echo count($ids) - $failed . ' passed, ' . $failed . " failed\n";
exit($failed === 0 ? 0 : 1);
