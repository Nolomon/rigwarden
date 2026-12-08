<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Git settings that keep the scratch repository apart from the caller's own
 * repository and config, even when the tests run from inside a git command.
 *
 * @return array<string, string|false>
 */
function scratchGitEnvironment(): array
{
    return [
        'GIT_DIR' => false,
        'GIT_WORK_TREE' => false,
        'GIT_INDEX_FILE' => false,
        'GIT_OBJECT_DIRECTORY' => false,
        'GIT_COMMON_DIR' => false,
        'GIT_CONFIG_GLOBAL' => '/dev/null',
        'GIT_CONFIG_NOSYSTEM' => '1',
    ];
}

/**
 * Run git in a scratch repository with a fixed identity and no hooks.
 */
function scratchGit(string $directory, string ...$arguments): void
{
    (new Process([
        'git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com',
        '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null',
        ...$arguments,
    ], $directory, scratchGitEnvironment()))->mustRun();
}

test('the phase stack script uses the default base when no other phase has branches', function () {
    $script = dirname(__DIR__, 2).'/.claude/skills/phase-review/scripts/stack.sh';
    $root = sys_get_temp_dir().'/phase-stack-'.bin2hex(random_bytes(6));
    $work = "{$root}/work";
    mkdir($work, recursive: true);

    try {
        scratchGit($root, 'init', '--quiet', '--bare', '--initial-branch=main', 'origin.git');
        scratchGit($work, 'init', '--quiet', '--initial-branch=main');
        scratchGit($work, 'commit', '--quiet', '--allow-empty', '-m', 'base');
        scratchGit($work, 'remote', 'add', 'origin', "{$root}/origin.git");
        scratchGit($work, 'push', '--quiet', 'origin', 'main');
        scratchGit($work, 'remote', 'set-head', 'origin', 'main');
        scratchGit($work, 'switch', '--quiet', '-c', 'phase1/01-first');
        scratchGit($work, 'commit', '--quiet', '--allow-empty', '-m', 'first');

        $stack = new Process([$script, '1'], $work, scratchGitEnvironment());
        $stack->run();

        expect($stack->getExitCode())->toBe(0)
            ->and($stack->getOutput())->toContain('base: origin/main');
    } finally {
        (new Filesystem)->deleteDirectory($root);
    }
});
