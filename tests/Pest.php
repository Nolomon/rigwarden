<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Closure-based feature tests run on the app's TestCase with a fresh
| database. The starter kit's class-based tests declare this themselves.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Scratch git repositories
|--------------------------------------------------------------------------
|
| Helpers for tests that run the Claude tooling scripts against a throwaway
| repository instead of this one.
|
*/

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
