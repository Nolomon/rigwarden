<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

test('the phase gate stops blocking after four attempts when the review can\'t start, and says so once', function () {
    $project = dirname(__DIR__, 2);
    $root = sys_get_temp_dir().'/phase-gate-'.bin2hex(random_bytes(6));
    $work = "{$root}/work";
    $files = new Filesystem;
    $files->ensureDirectoryExists("{$work}/.claude/hooks");
    $files->ensureDirectoryExists("{$work}/.claude/skills/phase-review/scripts");
    $files->copy("{$project}/.claude/hooks/phase-gate.mjs", "{$work}/.claude/hooks/phase-gate.mjs");
    $files->copy("{$project}/.claude/skills/phase-review/scripts/stack.sh", "{$work}/.claude/skills/phase-review/scripts/stack.sh");
    chmod("{$work}/.claude/skills/phase-review/scripts/stack.sh", 0755);
    $files->put("{$work}/PLAN.md", "# Plan\n\n## Phase 1: Test\n\n### Done when\n\n- [x] Everything.\n");
    $files->put("{$work}/.gitignore", "/.reviews\n");

    try {
        scratchGit($root, 'init', '--quiet', '--bare', '--initial-branch=main', 'origin.git');
        scratchGit($work, 'init', '--quiet', '--initial-branch=main');
        scratchGit($work, 'add', '--all');
        scratchGit($work, 'commit', '--quiet', '-m', 'base');
        scratchGit($work, 'remote', 'add', 'origin', "{$root}/origin.git");
        scratchGit($work, 'push', '--quiet', 'origin', 'main');
        scratchGit($work, 'remote', 'set-head', 'origin', 'main');
        // Never pushed, so the review can't start.
        scratchGit($work, 'switch', '--quiet', '-c', 'phase1/01-first');
        scratchGit($work, 'commit', '--quiet', '--allow-empty', '-m', 'first');

        $outputs = collect(range(1, 6))->map(function () use ($work) {
            $hook = new Process(['node', '.claude/hooks/phase-gate.mjs'], $work, scratchGitEnvironment());
            $hook->setInput('{"session_id":"test-session"}')->mustRun();

            return json_decode($hook->getOutput(), true);
        });

        expect($outputs->take(4)->pluck('decision')->all())->toBe(['block', 'block', 'block', 'block'])
            ->and($outputs->first()['reason'])->toContain("its review can't start")
            ->and($outputs->get(4))->not->toHaveKey('decision')
            ->and($outputs->get(4)['systemMessage'])->toContain('after 4 attempts')
            ->and($outputs->get(5))->toBeNull();
    } finally {
        $files->deleteDirectory($root);
    }
});
