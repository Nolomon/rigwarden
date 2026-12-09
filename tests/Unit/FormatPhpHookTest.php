<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

const UNFORMATTED_PHP = "<?php\n\$numbers=array( 1,2 );\n";

/**
 * Run the PostToolUse format hook as Claude Code would after editing $file.
 */
function runFormatHook(string $file): void
{
    $project = dirname(__DIR__, 2);

    (new Process(["{$project}/.claude/hooks/format-php.sh"], $project, ['CLAUDE_PROJECT_DIR' => $project]))
        ->setInput(json_encode(['tool_input' => ['file_path' => $file]], JSON_THROW_ON_ERROR))
        ->mustRun();
}

test('the format hook formats PHP files inside the project', function () {
    $file = dirname(__DIR__, 2).'/storage/framework/testing/format-hook-'.bin2hex(random_bytes(6)).'.php';
    (new Filesystem)->ensureDirectoryExists(dirname($file));
    file_put_contents($file, UNFORMATTED_PHP);

    try {
        runFormatHook($file);

        expect(file_get_contents($file))->not->toBe(UNFORMATTED_PHP)->toContain('$numbers = [1, 2];');
    } finally {
        unlink($file);
    }
});

test('the format hook leaves PHP files outside the project untouched', function () {
    $file = sys_get_temp_dir().'/format-hook-'.bin2hex(random_bytes(6)).'.php';
    file_put_contents($file, UNFORMATTED_PHP);

    try {
        runFormatHook($file);

        expect(file_get_contents($file))->toBe(UNFORMATTED_PHP);
    } finally {
        unlink($file);
    }
});
