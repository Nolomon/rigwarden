<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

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

/**
 * A scratch repository whose main ignores .reviews, as the app's does, with a
 * pushed origin. Returns its root and working copy.
 *
 * @return array{0: string, 1: string}
 */
function scratchPhaseRepository(): array
{
    $root = sys_get_temp_dir().'/phase-stack-'.bin2hex(random_bytes(6));
    $work = "{$root}/work";
    mkdir($work, recursive: true);

    scratchGit($root, 'init', '--quiet', '--bare', '--initial-branch=main', 'origin.git');
    scratchGit($work, 'init', '--quiet', '--initial-branch=main');
    file_put_contents("{$work}/.gitignore", "/.reviews\n");
    scratchGit($work, 'add', '.gitignore');
    scratchGit($work, 'commit', '--quiet', '-m', 'base');
    scratchGit($work, 'remote', 'add', 'origin', "{$root}/origin.git");
    scratchGit($work, 'push', '--quiet', 'origin', 'main');
    scratchGit($work, 'remote', 'set-head', 'origin', 'main');

    return [$root, $work];
}

/**
 * Commit one file on a new branch from the current one.
 */
function scratchLayer(string $work, string $branch, string $file, string $content = 'v1'): void
{
    scratchGit($work, 'switch', '--quiet', '-c', $branch);
    file_put_contents("{$work}/{$file}", $content);
    scratchGit($work, 'add', $file);
    scratchGit($work, 'commit', '--quiet', '-m', $branch);
}

/**
 * Run the stack script in the scratch repository and return its output.
 */
function runStackScript(string $work, string ...$arguments): string
{
    $script = dirname(__DIR__, 2).'/.claude/skills/phase-review/scripts/stack.sh';
    $stack = new Process([$script, ...$arguments], $work, scratchGitEnvironment());
    $stack->mustRun();

    return $stack->getOutput();
}

test('the phase stack script reviews only the layers above an earlier complete review', function () {
    [$root, $work] = scratchPhaseRepository();

    try {
        scratchLayer($work, 'phase1/01-first', 'first.txt');
        scratchLayer($work, 'phase1/02-second', 'second.txt');
        // The earlier review's fix branch sits right above the reviewed top.
        scratchLayer($work, 'phase1/03-review-fixes', 'fixes.txt');
        runStackScript($work, '--record', '1');

        scratchLayer($work, 'phase1/04-follow-up', 'follow-up.txt');
        $output = runStackScript($work, '1');

        expect($output)->toMatch('/- phase1\/01-first\n(?:.*\n)*?  reviewed: yes/')
            ->toMatch('/- phase1\/03-review-fixes\n(?:.*\n)*?  reviewed: yes/')
            ->toMatch('/- phase1\/04-follow-up\n(?:.*\n)*?  reviewed: no/')
            ->toContain('earlier reviews: the 3 lowest layers; review from phase1/04-follow-up')
            ->toContain('follow-up range: phase1/03-review-fixes...phase1/04-follow-up');

        // A rebase that changes no code keeps the earlier review.
        scratchGit($work, 'switch', '--quiet', 'main');
        file_put_contents("{$work}/unrelated.txt", 'main moved on');
        scratchGit($work, 'add', 'unrelated.txt');
        scratchGit($work, 'commit', '--quiet', '-m', 'unrelated');
        scratchGit($work, 'push', '--quiet', 'origin', 'main');
        scratchGit($work, 'switch', '--quiet', 'phase1/04-follow-up');
        scratchGit($work, 'rebase', '--quiet', '--update-refs', 'main');

        expect(runStackScript($work, '1'))
            ->toContain('earlier reviews: the 3 lowest layers; review from phase1/04-follow-up');
    } finally {
        (new Filesystem)->deleteDirectory($root);
    }
});

test('the phase stack script reviews everything above a layer that changed', function () {
    [$root, $work] = scratchPhaseRepository();

    try {
        scratchLayer($work, 'phase1/01-first', 'first.txt');
        scratchLayer($work, 'phase1/02-second', 'second.txt');
        runStackScript($work, '--record', '1');

        scratchGit($work, 'switch', '--quiet', 'phase1/01-first');
        file_put_contents("{$work}/first.txt", 'v2');
        scratchGit($work, 'commit', '--quiet', '--all', '-m', 'edit first');
        scratchGit($work, 'switch', '--quiet', 'phase1/02-second');
        scratchGit($work, 'rebase', '--quiet', 'phase1/01-first');

        $output = runStackScript($work, '1');

        // The second layer's own diff is unchanged, but the code under it isn't.
        expect($output)->not->toContain('reviewed: yes')
            ->toContain('earlier reviews: none, so review every layer')
            ->not->toContain('follow-up range');
    } finally {
        (new Filesystem)->deleteDirectory($root);
    }
});
