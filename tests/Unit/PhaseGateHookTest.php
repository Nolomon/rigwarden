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

test('the phase gate keeps a review after the stack is rebased onto a newer main, but not after its code changes', function () {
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

    $gate = function () use ($work): ?array {
        $hook = new Process(['node', '.claude/hooks/phase-gate.mjs'], $work, scratchGitEnvironment());
        $hook->setInput('{"session_id":"test-session"}')->mustRun();

        return json_decode($hook->getOutput(), true);
    };
    $head = function () use ($work): string {
        $process = new Process(['git', 'rev-parse', 'HEAD'], $work, scratchGitEnvironment());

        return trim($process->mustRun()->getOutput());
    };

    try {
        scratchGit($root, 'init', '--quiet', '--bare', '--initial-branch=main', 'origin.git');
        scratchGit($work, 'init', '--quiet', '--initial-branch=main');
        scratchGit($work, 'add', '--all');
        scratchGit($work, 'commit', '--quiet', '-m', 'base');
        scratchGit($work, 'remote', 'add', 'origin', "{$root}/origin.git");
        scratchGit($work, 'push', '--quiet', 'origin', 'main');
        scratchGit($work, 'remote', 'set-head', 'origin', 'main');

        scratchGit($work, 'switch', '--quiet', '-c', 'phase1/01-first');
        $files->put("{$work}/feature.txt", "phase work\n");
        scratchGit($work, 'add', 'feature.txt');
        scratchGit($work, 'commit', '--quiet', '-m', 'first');
        $files->ensureDirectoryExists("{$work}/.reviews");
        $files->put("{$work}/.reviews/phase-1.state", 'complete '.$head());
        expect($gate())->toBeNull();

        // Something unrelated lands on main, and the stack is rebased onto it.
        scratchGit($work, 'switch', '--quiet', 'main');
        $files->put("{$work}/other.txt", "merged elsewhere\n");
        scratchGit($work, 'add', 'other.txt');
        scratchGit($work, 'commit', '--quiet', '-m', 'unrelated');
        scratchGit($work, 'push', '--quiet', 'origin', 'main');
        scratchGit($work, 'switch', '--quiet', 'phase1/01-first');
        scratchGit($work, 'rebase', '--quiet', 'main');
        scratchGit($work, 'push', '--quiet', 'origin', 'phase1/01-first');
        expect($gate())->toBeNull();

        // The phase's own code changes after the review.
        $files->put("{$work}/feature.txt", "phase work, edited\n");
        scratchGit($work, 'commit', '--quiet', '--all', '-m', 'edit');
        scratchGit($work, 'push', '--quiet', 'origin', 'phase1/01-first');
        expect($gate())->toMatchArray(['decision' => 'block'])
            ->and($gate()['reason'])->toContain("hasn't been fully reviewed");
    } finally {
        $files->deleteDirectory($root);
    }
});
